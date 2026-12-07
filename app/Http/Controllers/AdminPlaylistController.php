<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminPlaylistController extends Controller
{
    public function index()
    {
        return Playlist::with('contents')->orderBy('id')->get()
            ->map(fn (Playlist $playlist) => $this->payload($playlist));
    }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $playlist = DB::transaction(function () use ($data) {
            $ids = $data['content_ids'];
            unset($data['content_ids']);
            $playlist = Playlist::create($data);
            $playlist->contents()->sync($this->positions($ids));

            return $playlist;
        });

        return response()->json($this->payload($playlist->fresh('contents')), 201);
    }

    public function update(Request $request, Playlist $playlist)
    {
        $data = $this->data($request);
        DB::transaction(function () use ($data, $playlist) {
            // Serialize order replacement with other writes to the same playlist.
            $locked = Playlist::whereKey($playlist->id)->lockForUpdate()->firstOrFail();
            $ids = $data['content_ids'];
            unset($data['content_ids']);
            $locked->update($data);
            $locked->contents()->sync($this->positions($ids));
        });

        return $this->payload($playlist->fresh('contents'));
    }

    public function destroy(Playlist $playlist)
    {
        $playlist->delete();

        return response()->noContent();
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'image_url' => ['nullable', 'url:http,https', 'max:2048'],
            'is_published' => ['required', 'boolean'],
            'content_ids' => ['present', 'array', 'max:1000'],
            'content_ids.*' => [
                'required', 'integer', 'distinct',
                Rule::exists('contents', 'id')->where(fn ($query) => $query->whereIn('type', ['podcast', 'sermon'])),
            ],
        ]);
    }

    private function positions(array $ids): array
    {
        $positions = [];
        foreach (array_values($ids) as $position => $id) {
            $positions[$id] = ['position' => $position];
        }

        return $positions;
    }

    private function payload(Playlist $playlist): array
    {
        return [
            'id' => $playlist->id,
            'title' => $playlist->title,
            'slug' => $playlist->slug,
            'description' => $playlist->description,
            'image_url' => $playlist->image_url,
            'is_published' => $playlist->is_published,
            'contents_count' => $playlist->contents->count(),
            'content_ids' => $playlist->contents->modelKeys(),
            'contents' => $playlist->contents->map(fn ($content) => $content->makeHidden('pivot')->toArray())->all(),
        ];
    }
}
