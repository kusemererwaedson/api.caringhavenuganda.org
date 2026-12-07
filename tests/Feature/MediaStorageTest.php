<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Tests\TestCase;

class MediaStorageTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $token = Str::random(80);
        DB::table('api_tokens')->insert(['user_id' => $user->id, 'token' => hash('sha256', $token), 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        $this->withToken($token);
    }

    private function configureR2(): void
    {
        config(['filesystems.media_disk' => 'r2', 'filesystems.disks.r2.key' => 'test-key', 'filesystems.disks.r2.secret' => 'test-secret', 'filesystems.disks.r2.bucket' => 'haven', 'filesystems.disks.r2.endpoint' => 'https://test.r2.cloudflarestorage.com', 'filesystems.disks.r2.url' => 'https://media.example.test']);
    }

    public function test_missing_r2_credentials_do_not_fall_back_to_local_storage(): void
    {
        $this->administrator();
        $this->configureR2();
        config(['filesystems.disks.r2.key' => null]);
        Storage::fake('public');

        $this->postJson('/api/admin/uploads', ['file' => UploadedFile::fake()->image('cover.png')])->assertStatus(503);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_upload_uses_selected_disk_and_returns_its_public_url(): void
    {
        $this->administrator();
        $this->configureR2();
        $disk = Storage::fake('r2', ['url' => 'https://media.example.test']);
        Storage::shouldReceive('disk')->with('r2')->andReturn($disk);
        // A fake disk honors its configured public URL just like the S3 adapter.
        $response = $this->postJson('/api/admin/uploads', ['file' => UploadedFile::fake()->image('cover.png')])->assertCreated();
        $this->assertStringStartsWith('https://media.example.test/media/', $response->json('url'));
        $this->assertCount(1, $disk->allFiles('media'));
    }

    public function test_provider_errors_are_reported_without_exposing_signed_urls(): void
    {
        $this->administrator();
        $this->configureR2();
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->andThrow(UnableToWriteFile::atLocation('media/test.png', 'provider details with secret=private'));
        Storage::shouldReceive('disk')->with('r2')->andReturn($disk);

        $this->postJson('/api/admin/uploads', ['file' => UploadedFile::fake()->image('cover.png')])->assertStatus(502)->assertJsonMissing(['secret' => 'private'])->assertJsonPath('message', 'Media storage is unavailable. Check the configured bucket access.');
    }
}
