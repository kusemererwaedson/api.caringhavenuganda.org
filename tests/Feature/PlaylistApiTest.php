<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Playlist;
use App\Models\User;
use Database\Seeders\PodcastPlaylistSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlaylistApiTest extends TestCase
{
    use RefreshDatabase;

    private function token(bool $admin): string
    {
        $user = User::factory()->create(['is_admin' => $admin]);
        $token = Str::random(64);
        DB::table('api_tokens')->insert([
            'user_id' => $user->id,
            'token' => hash('sha256', $token),
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    private function content(array $attributes = []): Content
    {
        return Content::create($attributes + [
            'type' => 'podcast',
            'title' => 'Test episode',
            'published_at' => now()->subMinute(),
            'video_url' => 'https://www.youtube.com/watch?v=Q0fdJjbDbSg',
        ]);
    }

    private function payload(array $ids = [], array $attributes = []): array
    {
        return $attributes + [
            'title' => 'Test playlist',
            'description' => 'Playlist description',
            'image_url' => null,
            'is_published' => true,
            'content_ids' => $ids,
        ];
    }

    public function test_public_playlists_only_expose_published_playlists_and_content_in_pivot_order(): void
    {
        $first = $this->content(['title' => 'First created']);
        $second = $this->content(['title' => 'Second created', 'type' => 'sermon']);
        $draft = $this->content(['title' => 'Private draft', 'published_at' => null]);
        $future = $this->content(['title' => 'Scheduled', 'published_at' => now()->addDay()]);
        $playlist = Playlist::create(['title' => 'Published playlist', 'is_published' => true]);
        $playlist->contents()->attach([
            $first->id => ['position' => 3],
            $draft->id => ['position' => 0],
            $second->id => ['position' => 1],
            $future->id => ['position' => 2],
        ]);
        $private = Playlist::create(['title' => 'Private playlist']);
        $private->contents()->attach($first, ['position' => 0]);

        $this->getJson('/api/playlists')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', $playlist->id)->assertJsonPath('0.contents_count', 2)
            ->assertJsonMissingPath('0.contents')->assertJsonMissing(['title' => 'Private playlist']);
        $this->getJson('/api/playlists/'.$playlist->id)->assertOk()
            ->assertJsonPath('contents_count', 2)->assertJsonCount(2, 'contents')
            ->assertJsonPath('contents.0.id', $second->id)
            ->assertJsonPath('contents.1.id', $first->id)
            ->assertJsonPath('contents.0.video_url', $second->video_url)
            ->assertJsonMissingPath('contents.0.pivot')
            ->assertJsonMissing(['title' => 'Private draft'])
            ->assertJsonMissing(['title' => 'Scheduled']);
        $this->getJson('/api/playlists/'.$private->id)->assertNotFound();
        $this->getJson('/api/playlists/999999')->assertNotFound();
    }

    public function test_empty_published_playlists_return_an_empty_contents_array(): void
    {
        $playlist = Playlist::create(['title' => 'Empty', 'is_published' => true]);
        $this->getJson('/api/playlists/'.$playlist->id)->assertOk()
            ->assertJsonPath('contents_count', 0)->assertJsonPath('contents', []);
    }

    public function test_every_admin_playlist_route_requires_admin_authentication(): void
    {
        $playlist = Playlist::create(['title' => 'Private']);
        $routes = [
            ['GET', '/api/admin/playlists'],
            ['POST', '/api/admin/playlists'],
            ['PUT', '/api/admin/playlists/'.$playlist->id],
            ['DELETE', '/api/admin/playlists/'.$playlist->id],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri, $this->payload())->assertUnauthorized();
        }
        $this->withToken($this->token(false));
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri, $this->payload())->assertForbidden();
        }
        $this->assertDatabaseCount('playlists', 1);
    }

    public function test_admin_can_create_reorder_publish_and_delete_without_deleting_content(): void
    {
        $first = $this->content();
        $second = $this->content(['published_at' => null, 'type' => 'sermon']);
        $third = $this->content();
        $this->withToken($this->token(true));
        $created = $this->postJson('/api/admin/playlists', $this->payload([$second->id, $first->id]))
            ->assertCreated()->assertJsonPath('slug', 'test-playlist')
            ->assertJsonPath('content_ids', [$second->id, $first->id])
            ->assertJsonPath('contents.0.id', $second->id);
        $id = $created->json('id');

        $this->getJson('/api/admin/playlists')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.contents_count', 2)
            ->assertJsonPath('0.content_ids', [$second->id, $first->id]);
        $this->putJson('/api/admin/playlists/'.$id, $this->payload([$third->id, $first->id], [
            'title' => 'Renamed playlist', 'is_published' => false, 'slug' => 'cannot-change-slug',
        ]))->assertOk()->assertJsonPath('slug', 'test-playlist')
            ->assertJsonPath('content_ids', [$third->id, $first->id])
            ->assertJsonPath('is_published', false);
        $this->assertDatabaseMissing('content_playlist', ['playlist_id' => $id, 'content_id' => $second->id]);
        $this->assertDatabaseHas('content_playlist', ['playlist_id' => $id, 'content_id' => $third->id, 'position' => 0]);
        $this->getJson('/api/playlists/'.$id)->assertNotFound();
        $this->deleteJson('/api/admin/playlists/'.$id)->assertNoContent();
        $this->assertDatabaseCount('content_playlist', 0);
        $this->assertDatabaseCount('contents', 3);
    }

    public function test_playlist_slugs_are_unique_and_empty_membership_can_be_saved(): void
    {
        $this->withToken($this->token(true));
        $this->postJson('/api/admin/playlists', $this->payload())->assertCreated()
            ->assertJsonPath('slug', 'test-playlist')->assertJsonPath('contents', []);
        $this->postJson('/api/admin/playlists', $this->payload())->assertCreated()
            ->assertJsonPath('slug', 'test-playlist-2')->assertJsonPath('content_ids', []);
    }

    public function test_admin_rejects_invalid_or_duplicate_members_and_does_not_partially_update(): void
    {
        $podcast = $this->content();
        $devotional = $this->content(['type' => 'devotional']);
        $event = $this->content(['type' => 'event']);
        $this->withToken($this->token(true));
        foreach ([[$podcast->id, $podcast->id], [$devotional->id], [$event->id], [999999], ['bad-id']] as $ids) {
            $this->postJson('/api/admin/playlists', $this->payload($ids))->assertUnprocessable();
        }
        foreach ([['title' => ''], ['title' => str_repeat('x', 256)], ['is_published' => 'yes'], ['image_url' => 'javascript:alert(1)'], ['content_ids' => 'invalid']] as $invalid) {
            $this->postJson('/api/admin/playlists', $this->payload([], $invalid))->assertUnprocessable();
        }
        $this->postJson('/api/admin/playlists', ['title' => 'Missing fields'])->assertUnprocessable();
        $this->assertDatabaseCount('playlists', 0);

        $playlist = Playlist::create(['title' => 'Unchanged', 'is_published' => false]);
        $playlist->contents()->attach($podcast, ['position' => 0]);
        $this->putJson('/api/admin/playlists/'.$playlist->id, $this->payload([$devotional->id]))->assertUnprocessable();
        $this->assertSame('Unchanged', $playlist->fresh()->title);
        $this->assertSame([$podcast->id], $playlist->contents()->get()->modelKeys());
    }

    public function test_podcast_seed_is_repeatable_ordered_and_preserves_existing_edits_and_extra_members(): void
    {
        Http::preventStrayRequests();
        $existing = $this->content([
            'title' => 'Admin title', 'speaker' => 'Admin speaker', 'published_at' => null,
            'video_url' => 'https://youtu.be/Q0fdJjbDbSg?si=existing',
        ]);
        $extra = $this->content(['title' => 'Extra episode', 'video_url' => 'https://example.com/video.mp4']);
        $playlist = Playlist::create(['title' => 'Admin playlist title', 'slug' => 'podcast', 'is_published' => false]);
        $playlist->contents()->attach($extra, ['position' => 0]);
        $this->seed(PodcastPlaylistSeeder::class);
        $this->seed(PodcastPlaylistSeeder::class);

        $videos = json_decode(file_get_contents(database_path('seeders/data/podcast-videos.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(10, $videos);
        $this->assertDatabaseCount('playlists', 1);
        $this->assertDatabaseCount('contents', 11);
        $this->assertDatabaseCount('content_playlist', 11);
        $items = $playlist->fresh('contents')->contents;
        $this->assertSame($existing->id, $items[0]->id);
        $this->assertSame('Admin title', $items[0]->title);
        $this->assertSame('Admin speaker', $items[0]->speaker);
        $this->assertNull($items[0]->published_at);
        $this->assertSame('https://youtu.be/Q0fdJjbDbSg?si=existing', $items[0]->video_url);
        foreach (array_slice($videos, 1, null, true) as $position => $video) {
            $this->assertSame($video['canonical_url'], $items[$position]->video_url);
            $this->assertSame($video['title'], $items[$position]->title);
            $this->assertSame($video['author_name'], $items[$position]->speaker);
            $this->assertSame('podcast', $items[$position]->type);
            $this->assertTrue($items[$position]->published_at->lte(now()));
        }
        $this->assertSame($extra->id, $items[10]->id);
        $this->assertSame(range(0, 10), $items->pluck('pivot.position')->all());
        $this->assertSame('Admin playlist title', $playlist->fresh()->title);
        $this->assertFalse($playlist->fresh()->is_published);
        Http::assertNothingSent();
    }

    public function test_podcast_seed_creates_ten_published_videos_and_public_playlist_in_requested_order(): void
    {
        $ids = ['Q0fdJjbDbSg', 'Bml513AWEuQ', 'qWQzLnJLbko', 'd5nYuSybtEY', '_nWtHj0Vrmw', '3zcsa7G-A7Y', 'Pn7iXHT8rQI', '47TThiYpyt4', 'jSPtQrqfYbU', 'sd5Jf2J9kVE'];
        $this->seed(PodcastPlaylistSeeder::class);
        $this->seed(PodcastPlaylistSeeder::class);
        $this->assertDatabaseCount('contents', 10);
        $this->assertDatabaseCount('content_playlist', 10);
        $playlist = Playlist::where('slug', 'podcast')->firstOrFail();
        $this->getJson('/api/playlists/'.$playlist->id)->assertOk()
            ->assertJsonPath('title', 'Podcast')->assertJsonPath('is_published', true)
            ->assertJsonPath('contents_count', 10);
        $this->assertSame(
            array_map(fn ($id) => 'https://www.youtube.com/watch?v='.$id, $ids),
            $playlist->contents()->get()->pluck('video_url')->all(),
        );
    }
}
