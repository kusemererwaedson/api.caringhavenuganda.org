<?php

use App\Http\Controllers\AdminController as HavenAdminController;
use App\Http\Controllers\AdminPlaylistController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingPaymentController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\GivingController;
use App\Http\Controllers\PaymentNotificationController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\NewsPostController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\ApiToken;
use App\Models\NewsPost;
use App\Models\Project;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['status' => 'ok', 'application' => 'Caring Haven']);
Route::get('/contents', [ContentController::class, 'index']);
Route::get('/contents/{content}', [ContentController::class, 'show']);
Route::get('/playlists', [PlaylistController::class, 'index']);
Route::get('/playlists/{playlist}', [PlaylistController::class, 'show'])->whereNumber('playlist');
Route::get('/settings', [ContentController::class, 'settings']);
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::match(['get', 'post'], '/giving/ipn', [PaymentNotificationController::class, 'ipn'])->middleware('throttle:60,1');

Route::middleware(ApiToken::class)->group(function () {
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'update']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/favorites', [ContentController::class, 'favorites']);
    Route::put('/favorites/{content}', [ContentController::class, 'favorite']);
    Route::delete('/favorites/{content}', [ContentController::class, 'unfavorite']);
    Route::get('/bookings', [ContentController::class, 'bookings']);
    Route::post('/bookings', [ContentController::class, 'book'])->middleware('throttle:5,1');
    Route::post('/bookings/{id}/pay', [BookingPaymentController::class, 'store'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/bookings/payment/status/{tracking}', [BookingPaymentController::class, 'status']);
    Route::get('/giving', [GivingController::class, 'index']);
    Route::post('/giving', [GivingController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/giving/status/{tracking}', [GivingController::class, 'status']);
    Route::prefix('admin')->middleware(AdminOnly::class)->group(function () {
        Route::post('/uploads', [UploadController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/stats', [HavenAdminController::class, 'stats']);
        Route::get('/contents', [HavenAdminController::class, 'index']);
        Route::post('/contents', [HavenAdminController::class, 'store']);
        Route::put('/contents/{content}', [HavenAdminController::class, 'update']);
        Route::delete('/contents/{content}', [HavenAdminController::class, 'destroy']);
        Route::get('/playlists', [AdminPlaylistController::class, 'index']);
        Route::post('/playlists', [AdminPlaylistController::class, 'store']);
        Route::put('/playlists/{playlist}', [AdminPlaylistController::class, 'update'])->whereNumber('playlist');
        Route::delete('/playlists/{playlist}', [AdminPlaylistController::class, 'destroy'])->whereNumber('playlist');
        Route::get('/bookings', [HavenAdminController::class, 'bookings']);
        Route::patch('/bookings/{id}', [HavenAdminController::class, 'booking']);
        Route::delete('/bookings/{id}', [HavenAdminController::class, 'destroyBooking']);
        Route::get('/counselling-packages', [HavenAdminController::class, 'packages']);
        Route::put('/counselling-packages', [HavenAdminController::class, 'savePackages']);
        Route::get('/donations', [HavenAdminController::class, 'donations']);
        Route::put('/settings', [HavenAdminController::class, 'settings']);
    });
});

Route::get('/home', function () {
    return response()->json([
        'projects' => Project::query()->where('status', 'published')->latest()->take(3)->get(),
        'stories' => NewsPost::query()->whereNotNull('published_at')->latest('published_at')->take(3)->get(),
    ]);
});

Route::get('/projects', [ProjectController::class, 'index']);
Route::get('/stories', [NewsPostController::class, 'index']);
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:10,1');
Route::post('/admin/login', [AdminController::class, 'login'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->prefix('admin')->group(function () {
    Route::post('/logout', [AdminController::class, 'logout']);
    Route::get('/dashboard', [AdminController::class, 'dashboard']);
    Route::apiResource('projects', ProjectController::class)->except(['show']);
    Route::apiResource('stories', NewsPostController::class)->except(['show']);
});
