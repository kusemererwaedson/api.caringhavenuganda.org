<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HavenApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_uploads_require_admin_and_reject_executables(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $member=$this->token();
        $this->withToken($member)->postJson('/api/admin/uploads')->assertForbidden();
        $admin=$this->token(true);
        $this->withToken($admin)->postJson('/api/admin/uploads',['file'=>\Illuminate\Http\UploadedFile::fake()->create('unsafe.php',1,'application/x-php')])->assertUnprocessable();
        $response=$this->withToken($admin)->postJson('/api/admin/uploads',['file'=>\Illuminate\Http\UploadedFile::fake()->image('cover.png')])->assertCreated();
        $this->assertStringContainsString('/storage/media/',$response->json('url'));
    }

    private function token(bool $admin = false): string
    {
        $email = ($admin ? 'admin' : 'member').uniqid().'@example.com';
        $response = $this->postJson('/api/register', ['name' => 'Test Member', 'email' => $email, 'password' => 'test-password-123', 'is_admin' => true])->assertCreated();
        $user = User::where('email', $email)->first();
        $this->assertFalse($user->is_admin);
        if ($admin) {
            $user->forceFill(['is_admin' => true])->save();
        }

        return $response->json('token');
    }

    public function test_authentication_permissions_and_revocation(): void
    {
        $token = $this->token();
        $this->withToken($token)->getJson('/api/profile')->assertOk();
        $this->withToken($token)->getJson('/api/admin/stats')->assertForbidden();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->withToken($token)->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_drafts_and_future_content_are_private_and_favorites_are_idempotent(): void
    {
        $visible = Content::create(['type' => 'devotional', 'title' => 'Visible', 'published_at' => now()->subMinute()]);
        Content::create(['type' => 'sermon', 'title' => 'Draft']);
        $future = Content::create(['type' => 'sermon', 'title' => 'Scheduled', 'published_at' => now()->addDay()]);
        $this->getJson('/api/contents')->assertJsonCount(1, 'data');
        $this->getJson('/api/contents/'.$future->id)->assertNotFound();
        $token = $this->token();
        $this->withToken($token)->putJson('/api/favorites/'.$visible->id)->assertOk();
        $this->withToken($token)->putJson('/api/favorites/'.$visible->id)->assertOk();
        $this->withToken($token)->getJson('/api/favorites')->assertJsonCount(1);
        $this->withToken($token)->putJson('/api/favorites/'.$future->id)->assertNotFound();
    }

    public function test_counselling_is_private_and_dates_are_normalized(): void
    {
        $first = $this->token();
        $this->withToken($first)->postJson('/api/bookings', ['topic' => 'Faith', 'mode' => 'online', 'requested_at' => now()->subDay()->toIso8601String()])->assertUnprocessable();
        $this->withToken($first)->postJson('/api/bookings', ['topic' => 'Faith', 'mode' => 'online', 'requested_at' => now()->addDay()->toIso8601String(), 'package' => '4-Session Journey', 'message' => 'Private note'])->assertCreated();
        $second = $this->token();
        $this->withToken($second)->getJson('/api/bookings')->assertJsonCount(0);
        $this->withToken($first)->getJson('/api/bookings')->assertJsonCount(1)->assertJsonPath('0.package', '4-Session Journey')->assertJsonMissing(['message' => 'Private note']);
    }

    public function test_counselling_packages_are_public_and_admin_editable(): void
    {
        $packages = $this->getJson('/api/settings')->assertOk()->json('counselling_packages');
        $this->assertSame('Single Session', $packages[0]['name']);
        $this->assertNull($packages[0]['price_ugx']);

        $member = $this->token();
        $this->withToken($member)->getJson('/api/admin/counselling-packages')->assertForbidden();
        $this->withToken($member)->putJson('/api/admin/counselling-packages', ['packages' => [['name' => 'Taster', 'sessions' => 1, 'price_ugx' => 25000]]])->assertForbidden();

        $admin = $this->token(true);
        $this->withToken($admin)->putJson('/api/admin/counselling-packages', ['packages' => []])->assertUnprocessable();
        $this->withToken($admin)->putJson('/api/admin/counselling-packages', ['packages' => [['name' => 'Taster', 'sessions' => 0]]])->assertUnprocessable();
        $saved = $this->withToken($admin)->putJson('/api/admin/counselling-packages', ['packages' => [
            ['name' => 'Taster', 'sessions' => 1, 'minutes' => 45, 'price_ugx' => 25000, 'compare_at_ugx' => 30000, 'description' => 'One short session.', 'active' => true],
            ['name' => 'Retreat Package', 'sessions' => 2, 'price_ugx' => null, 'active' => false],
        ]])->assertOk();
        $this->assertSame(25000, $saved->json('packages.0.price_ugx'));
        $this->assertSame(45, $saved->json('packages.0.minutes'));
        $this->assertFalse($saved->json('packages.1.active'));

        // A booking stores the package name, so two packages cannot share one.
        $this->withToken($admin)->putJson('/api/admin/counselling-packages', ['packages' => [
            ['name' => 'Same', 'sessions' => 1],
            ['name' => 'Same', 'sessions' => 2],
        ]])->assertUnprocessable();

        // Hidden packages leave the member list but stay visible to admins.
        $public = $this->getJson('/api/settings')->assertOk()->json('counselling_packages');
        $this->assertCount(1, $public);
        $this->assertSame('Taster', $public[0]['name']);
        $this->assertCount(2, $this->withToken($admin)->getJson('/api/admin/counselling-packages')->assertOk()->json('packages'));
    }

    public function test_admin_can_publish_and_invalid_stream_hosts_are_rejected(): void
    {
        $token = $this->token(true);
        $this->withToken($token)->postJson('/api/admin/contents', ['type' => 'sermon', 'title' => 'New sermon', 'category' => 'Faith', 'audience' => 'adult', 'published_at' => now()->toIso8601String()])->assertCreated();
        $this->getJson('/api/contents?type=sermon&search=New')->assertJsonCount(1, 'data');
        $this->withToken($token)->putJson('/api/admin/settings', ['about' => 'About', 'contact_email' => 'hello@example.com', 'live_title' => 'Live', 'live_iframe_url' => 'https://evil.example/iframe'])->assertUnprocessable();
    }

    public function test_giving_is_disabled_without_credentials(): void
    {
        config(['haven.pesapal.key' => null]);
        $this->withToken($this->token())->postJson('/api/giving', ['amount' => 10000, 'purpose' => 'General ministry'])->assertStatus(503);
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_ipn_verifies_amount_reference_and_currency_before_completing(): void
    {
        config(['haven.pesapal.key' => 'key', 'haven.pesapal.secret' => 'secret', 'haven.pesapal.ipn_id' => 'ipn']);
        $user = User::factory()->create();
        DB::table('donations')->insert(['id' => 'donation-1', 'user_id' => $user->id, 'amount' => 10000, 'currency' => 'UGX', 'purpose' => 'General ministry', 'tracking_id' => 'tracking-1', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['*/Auth/RequestToken' => Http::response(['token' => 'provider-token']), '*/Transactions/GetTransactionStatus*' => Http::sequence()->push(['merchant_reference' => 'donation-1', 'currency' => 'UGX', 'amount' => 1, 'status_code' => 1])->push(['merchant_reference' => 'donation-1', 'currency' => 'UGX', 'amount' => 10000, 'status_code' => 1])]);
        $this->postJson('/api/giving/ipn', ['OrderTrackingId' => 'tracking-1', 'OrderMerchantReference' => 'donation-1'])->assertStatus(502);
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'pending']);
        $this->postJson('/api/giving/ipn', ['OrderTrackingId' => 'tracking-1', 'OrderMerchantReference' => 'donation-1'])->assertOk();
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'completed']);
    }
}
