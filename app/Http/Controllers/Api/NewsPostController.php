<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NewsPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NewsPostController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(NewsPost::query()->whereNotNull('published_at')->latest('published_at')->get());
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(NewsPost::create($this->validated($request)), 201);
    }

    public function update(Request $request, NewsPost $story): JsonResponse
    {
        $story->update($this->validated($request, $story));

        return response()->json($story->refresh());
    }

    public function destroy(NewsPost $story): JsonResponse
    {
        $story->delete();

        return response()->json(['message' => 'Story deleted.']);
    }

    private function validated(Request $request, ?NewsPost $newsPost = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220', 'alpha_dash', Rule::unique('news_posts', 'slug')->ignore($newsPost?->id)],
            'category' => ['required', 'string', 'max:100'],
            'excerpt' => ['required', 'string', 'max:1000'],
            'image' => ['required', 'string', 'max:2048'],
            'published_at' => ['nullable', 'date'],
        ]);

        $data['slug'] = $data['slug'] ?? Str::slug($data['title']);

        return $data;
    }
}
