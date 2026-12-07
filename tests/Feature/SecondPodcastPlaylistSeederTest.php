<?php

namespace Tests\Feature;

use App\Models\Playlist;
use Database\Seeders\PodcastPlaylistSeeder;
use Database\Seeders\SecondPodcastPlaylistSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecondPodcastPlaylistSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_second_playlist_is_ordered_repeatable_and_preserves_the_first_playlist(): void
    {
        Http::preventStrayRequests();
        $this->seed(PodcastPlaylistSeeder::class);
        $original = Playlist::where('slug', 'podcast')->firstOrFail();
        $originalSnapshot = $original->load('contents')->toArray();

        $this->seed(SecondPodcastPlaylistSeeder::class);
        $second = Playlist::where('slug', 'podcast-2')->firstOrFail();
        $secondIds = $second->contents()->get()->modelKeys();
        $this->seed(SecondPodcastPlaylistSeeder::class);

        $this->assertDatabaseCount('playlists', 2);
        $this->assertDatabaseCount('contents', 21);
        $this->assertDatabaseCount('content_playlist', 21);
        $this->assertSame($originalSnapshot, $original->fresh('contents')->toArray());
        $this->assertSame($secondIds, $second->contents()->get()->modelKeys());

        $ids = ['qoKhKACCByw', '4n54VgXxr8M', 'tpRzUJj8sBM', 'c1BrxrvE334', 'pLno2Bncr5E', 'zkqxLmuATqU', 'oDENJalQW3o', 'KGuK4rI9xA4', 'RXHsLx33Tvc', 'XHv7ScwrZoI', 'dk6Dj5sAtgM'];
        $response = $this->getJson('/api/playlists/'.$second->id)->assertOk()
            ->assertJsonPath('title', 'Podcast 2')->assertJsonPath('is_published', true)
            ->assertJsonPath('contents_count', 11);
        $this->assertSame(
            array_map(fn ($id) => 'https://www.youtube.com/watch?v='.$id, $ids),
            array_column($response->json('contents'), 'video_url'),
        );
        $this->assertSame(range(0, 10), $second->contents()->get()->pluck('pivot.position')->all());
        Http::assertNothingSent();
    }
}
