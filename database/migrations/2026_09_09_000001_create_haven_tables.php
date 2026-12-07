<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_admin')->default(false);
            $t->string('phone')->nullable();
        });
        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token', 64)->unique();
            $t->timestamp('expires_at');
            $t->timestamps();
        });
        Schema::create('contents', function (Blueprint $t) {
            $t->id();
            $t->string('type')->index();
            $t->string('title');
            $t->string('category')->default('Faith');
            $t->string('audience')->default('adult');
            $t->string('speaker')->nullable();
            $t->text('excerpt')->nullable();
            $t->longText('body')->nullable();
            $t->string('scripture')->nullable();
            $t->text('image_url')->nullable();
            $t->text('audio_url')->nullable();
            $t->text('video_url')->nullable();
            $t->unsignedInteger('duration')->default(0);
            $t->boolean('featured')->default(false);
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
        });
        Schema::create('favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('content_id')->constrained('contents')->cascadeOnDelete();
            $t->unique(['user_id', 'content_id']);
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('topic');
            $t->string('mode');
            $t->dateTime('requested_at');
            $t->text('message')->nullable();
            $t->string('status')->default('pending');
            $t->text('admin_note')->nullable();
            $t->timestamps();
        });
        Schema::create('donations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('currency', 3)->default('UGX');
            $t->string('purpose');
            $t->string('status')->default('pending');
            $t->string('tracking_id')->nullable()->unique();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->longText('value')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['settings', 'donations', 'bookings', 'favorites', 'contents', 'api_tokens'] as $table) {
            Schema::dropIfExists($table);
        } Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['is_admin', 'phone']));
    }
};
