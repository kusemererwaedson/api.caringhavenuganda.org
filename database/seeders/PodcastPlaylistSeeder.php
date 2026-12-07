<?php

namespace Database\Seeders;

use App\Models\Content;
use App\Models\Playlist;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PodcastPlaylistSeeder extends Seeder
{
    protected string $playlistSlug = 'podcast';

    protected string $playlistTitle = 'Podcast';

    protected string $metadataFile = 'podcast-videos.json';

    public function run(): void
    {
        // Captured YouTube oEmbed metadata; this seeder never makes network requests.
        $videos = json_decode(file_get_contents(__DIR__.'/data/'.$this->metadataFile), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($videos) {
            $playlist = Playlist::firstOrCreate(['slug' => $this->playlistSlug], [
                'title' => $this->playlistTitle,
                'description' => 'Watch conversations and messages from Caring Haven Uganda.',
                'image_url' => $videos[0]['thumbnail_url'],
                'is_published' => true,
            ]);
            $playlist = Playlist::whereKey($playlist->id)->lockForUpdate()->firstOrFail();

            $existingByVideo = [];
            foreach (Content::whereNotNull('video_url')->orderBy('id')->get() as $content) {
                $videoId = $this->youtubeId($content->video_url);
                if ($videoId !== null && ! isset($existingByVideo[$videoId])) {
                    $existingByVideo[$videoId] = $content;
                }
            }

            $orderedIds = [];
            foreach ($videos as $video) {
                // Reuse matching videos without overwriting any administrator changes,
                // including publication state and an existing shortened YouTube URL.
                $content = $existingByVideo[$video['youtube_id']] ?? Content::create([
                    'type' => 'podcast',
                    'title' => $video['title'],
                    'category' => 'Community',
                    'audience' => 'adult',
                    'speaker' => $video['author_name'],
                    'image_url' => $video['thumbnail_url'],
                    'video_url' => $video['canonical_url'],
                    'featured' => false,
                    'published_at' => now(),
                ]);
                $existingByVideo[$video['youtube_id']] = $content;
                $orderedIds[] = $content->id;
            }

            // Keep additional administrator-added entries after the requested videos,
            // retaining their relative order. The requested videos stay ordered.
            foreach ($playlist->contents()->get() as $content) {
                if (! in_array($content->id, $orderedIds, true)) {
                    $orderedIds[] = $content->id;
                }
            }
            $positions = [];
            foreach (array_values(array_unique($orderedIds)) as $position => $id) {
                $positions[$id] = ['position' => $position];
            }
            $playlist->contents()->syncWithoutDetaching($positions);
        });
    }

    private function youtubeId(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $segments = explode('/', trim($parts['path'] ?? '', '/'));
        $id = null;
        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $id = $segments[0] ?? null;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if (($segments[0] ?? '') === 'watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? null;
            } elseif (in_array($segments[0] ?? '', ['embed', 'shorts', 'live'], true)) {
                $id = $segments[1] ?? null;
            }
        }

        return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) ? $id : null;
    }
}
