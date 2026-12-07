<?php

namespace App\Http\Controllers;

use App\Models\Playlist;

class PlaylistController extends Controller
{
    public function index()
    {
        return Playlist::published()
            ->withCount(['contents' => fn ($query) => $query->published()])
            ->orderBy('id')
            ->get()
            ->map(fn (Playlist $playlist) => $this->summary($playlist));
    }

    public function show(Playlist $playlist)
    {
        abort_unless($playlist->is_published, 404);
        $playlist->load(['contents' => fn ($query) => $query->published()]);
        $playlist->contents_count = $playlist->contents->count();

        return $this->summary($playlist) + [
            'contents' => $playlist->contents->map(fn ($content) => $content->makeHidden('pivot')->toArray())->all(),
        ];
    }

    private function summary(Playlist $playlist): array
    {
        return [
            'id' => $playlist->id,
            'title' => $playlist->title,
            'slug' => $playlist->slug,
            'description' => $playlist->description,
            'image_url' => $playlist->image_url,
            'is_published' => $playlist->is_published,
            'contents_count' => (int) $playlist->contents_count,
        ];
    }
}
