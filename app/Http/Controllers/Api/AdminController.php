<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\NewsPost;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();
        if (! $user || $user->role !== 'admin' || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match an administrator account.'],
            ]);
        }

        return response()->json([
            'token' => $user->createToken('admin-dashboard')->plainTextToken,
            'user' => $user->only(['id', 'name', 'email']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    public function dashboard(): JsonResponse
    {
        return response()->json([
            'projects' => Project::query()->latest()->get(),
            'stories' => NewsPost::query()->latest('published_at')->get(),
            'messages' => ContactMessage::query()->latest()->limit(5)->get(),
            'stats' => [
                'projects' => Project::count(),
                'stories' => NewsPost::count(),
                'messages' => ContactMessage::count(),
            ],
        ]);
    }
}
