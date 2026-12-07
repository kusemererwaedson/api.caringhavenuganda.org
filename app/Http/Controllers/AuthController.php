<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private function session(User $user)
    {
        $token = Str::random(80);
        DB::table('api_tokens')->insert(['user_id' => $user->id, 'token' => hash('sha256', $token), 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);

        return ['user' => $user, 'token' => $token];
    }

    public function register(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:10|max:128']);

        return response()->json($this->session(User::create($data)), 201);
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

return $this->session($user);
    }

    public function profile(Request $r)
    {
        return $r->user();
    }

    public function update(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:100', 'phone' => 'nullable|string|max:30']);
        $r->user()->forceFill($data)->save();

        return $r->user();
    }

    public function logout(Request $r)
    {
        DB::table('api_tokens')->where('token', hash('sha256', $r->bearerToken()))->delete();

        return ['message' => 'Signed out'];
    }
}
