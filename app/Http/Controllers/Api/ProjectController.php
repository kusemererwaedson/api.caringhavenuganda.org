<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Project::query()->where('status', 'published')->latest()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $project = Project::create($this->validated($request));

        return response()->json($project, 201);
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $project->update($this->validated($request, $project));

        return response()->json($project->refresh());
    }

    public function destroy(Project $project): JsonResponse
    {
        $project->delete();

        return response()->json(['message' => 'Project deleted.']);
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:180', 'alpha_dash', Rule::unique('projects', 'slug')->ignore($project?->id)],
            'category' => ['required', 'string', 'max:100'],
            'summary' => ['required', 'string', 'max:1000'],
            'image' => ['required', 'string', 'max:2048'],
            'status' => ['required', 'in:published,draft'],
        ]);

        $data['slug'] = $data['slug'] ?? Str::slug($data['title']);

        return $data;
    }
}
