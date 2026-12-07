<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PesapalConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'haven.web_url' => 'https://haven.example/',
            'haven.pesapal.url' => 'https://pay.pesapal.com/v3/api',
            'haven.pesapal.key' => 'test-key',
            'haven.pesapal.secret' => 'test-secret',
            'haven.pesapal.ipn_id' => 'test-ipn',
            'haven.pesapal.ipn_url' => 'https://api.haven.example/api/giving/ipn',
        ]);
    }

    public function test_environment_selects_the_api_and_preserves_an_explicit_url_override(): void
    {
        $configuration = $this->configuration([
            'PESAPAL_ENV' => 'live',
            'PESAPAL_URL' => '',
            'PESAPAL_CURRENCY' => 'ugx',
            'PESAPAL_COUNTRY_CODE' => 'ug',
            'PESAPAL_IPN_URL' => 'https://api.haven.example/api/giving/ipn',
            'PESAPAL_CALLBACK_URL' => 'https://api.haven.example/response-page',
            'PESAPAL_CANCELLATION_URL' => 'https://api.haven.example/payment/cancelled',
        ]);

        $this->assertSame('live', $configuration['environment']);
        $this->assertSame('https://pay.pesapal.com/v3/api', $configuration['url']);
        $this->assertSame('UGX', $configuration['currency']);
        $this->assertSame('UG', $configuration['country_code']);
        $this->assertSame('https://api.haven.example/api/giving/ipn', $configuration['ipn_url']);
        $this->assertSame('https://api.haven.example/response-page', $configuration['callback_url']);
        $this->assertSame('https://api.haven.example/payment/cancelled', $configuration['cancellation_url']);
        $this->assertSame('https://cybqa.pesapal.com/pesapalv3/api', $this->configuration([
            'PESAPAL_ENV' => 'sandbox', 'PESAPAL_URL' => '',
        ])['url']);
        $this->assertSame('https://payments.example/api', $this->configuration([
            'PESAPAL_ENV' => 'live', 'PESAPAL_URL' => 'https://payments.example/api',
        ])['url']);
    }

    public function test_checkout_uses_configured_currency_country_and_return_urls(): void
    {
        config([
            'haven.pesapal.currency' => 'KES',
            'haven.pesapal.country_code' => 'KE',
            'haven.pesapal.callback_url' => 'https://api.haven.example/response-page',
            'haven.pesapal.cancellation_url' => 'https://api.haven.example/payment/cancelled',
        ]);
        Http::fake([
            'https://pay.pesapal.com/v3/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://pay.pesapal.com/v3/api/URLSetup/GetIpnList' => Http::response([
                ['ipn_id' => 'test-ipn', 'url' => 'https://api.haven.example/api/giving/ipn', 'error' => null, 'status' => '200'],
            ]),
            'https://pay.pesapal.com/v3/api/Transactions/SubmitOrderRequest' => Http::response([
                'order_tracking_id' => 'tracking-1',
                'redirect_url' => 'https://pay.pesapal.com/checkout/1',
            ]),
        ]);
        $user = User::factory()->create();
        $response = $this->withToken($this->token($user))->postJson('/api/giving', [
            'amount' => 10000, 'purpose' => 'General ministry',
        ])->assertOk()->assertJsonPath('redirect_url', 'https://pay.pesapal.com/checkout/1');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://pay.pesapal.com/v3/api/Transactions/SubmitOrderRequest'
            && $request->hasHeader('Authorization', 'Bearer provider-token')
            && $request['id'] === $response->json('id')
            && $request['currency'] === 'KES'
            && $request['amount'] == 10000
            && $request['callback_url'] === 'https://api.haven.example/response-page'
            && $request['cancellation_url'] === 'https://api.haven.example/payment/cancelled'
            && $request['notification_id'] === 'test-ipn'
            && $request['billing_address']['country_code'] === 'KE'
            && $request['billing_address']['email_address'] === $user->email);
        Http::assertSentCount(3);
        $this->assertDatabaseHas('donations', [
            'id' => $response->json('id'), 'user_id' => $user->id,
            'currency' => 'KES', 'tracking_id' => 'tracking-1', 'status' => 'pending',
        ]);
    }

    public function test_checkout_rejects_a_registration_for_another_application_before_creating_a_donation(): void
    {
        Http::fake([
            'https://pay.pesapal.com/v3/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://pay.pesapal.com/v3/api/URLSetup/GetIpnList' => Http::response([
                ['ipn_id' => 'test-ipn', 'url' => 'https://another-application.example/ipn', 'error' => null, 'status' => '200'],
            ]),
        ]);

        $this->withToken($this->token(User::factory()->create()))->postJson('/api/giving', [
            'amount' => 10000, 'purpose' => 'General ministry',
        ])->assertStatus(503)->assertJsonPath('message', 'Giving is unavailable because payment notifications are not configured for Caring Haven. Please contact Caring Haven.');

        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/Transactions/SubmitOrderRequest'));
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_checkout_rejects_an_unregistered_ipn_before_creating_a_donation(): void
    {
        Http::fake([
            'https://pay.pesapal.com/v3/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://pay.pesapal.com/v3/api/URLSetup/GetIpnList' => Http::response([]),
        ]);

        $this->withToken($this->token(User::factory()->create()))->postJson('/api/giving', [
            'amount' => 10000, 'purpose' => 'General ministry',
        ])->assertStatus(503);

        Http::assertSentCount(2);
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_checkout_registration_failure_returns_a_generic_error_without_provider_details(): void
    {
        Http::fake([
            'https://pay.pesapal.com/v3/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://pay.pesapal.com/v3/api/URLSetup/GetIpnList' => Http::sequence()
                ->push(['error' => 'Sensitive provider details'], 500)
                ->push('Malformed provider details')
                ->push([['ipn_id' => 'test-ipn', 'url' => 'https://api.haven.example/api/giving/ipn', 'error' => 'Sensitive provider details', 'status' => '500']])
                ->pushFailedConnection('Sensitive provider details'),
        ]);
        $this->withToken($this->token(User::factory()->create()));

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/giving', ['amount' => 10000, 'purpose' => 'General ministry'])
                ->assertStatus(503)->assertJsonPath('message', 'Payment notification configuration could not be verified. Please try again later.')
                ->assertDontSee('provider details');
        }

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/Transactions/SubmitOrderRequest'));
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_callback_only_forwards_the_reference_and_does_not_trust_payment_status(): void
    {
        Http::fake();
        $this->donation(User::factory()->create());

        $this->get('/response-page?'.http_build_query([
            'OrderTrackingId' => 'tracking-1',
            'OrderMerchantReference' => 'donation-1',
            'status_code' => 1,
            'status' => 'completed',
            'redirect_url' => 'https://attacker.example',
        ]))->assertRedirect('https://haven.example/giving?OrderTrackingId=tracking-1');
        $this->get('/response-page')->assertRedirect('https://haven.example/giving');

        Http::assertNothingSent();
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'pending']);
    }

    public function test_callback_rejects_invalid_references_without_redirecting_to_the_referrer(): void
    {
        Http::fake();
        $this->withHeader('Referer', 'https://attacker.example')
            ->get('/response-page?OrderTrackingId[]=tracking-1')->assertStatus(422);
        $this->get('/response-page?OrderTrackingId='.str_repeat('x', 101))->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_cancellation_does_not_change_payment_state_or_forward_untrusted_queries(): void
    {
        Http::fake();
        $this->donation(User::factory()->create());

        $this->get('/payment/cancelled?OrderTrackingId=tracking-1&status=completed&redirect_url=https://attacker.example')
            ->assertRedirect('https://haven.example/giving');

        Http::assertNothingSent();
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'pending']);
    }

    public function test_status_requires_ownership_and_verifies_with_the_provider(): void
    {
        $owner = User::factory()->create();
        $this->donation($owner);
        Http::fake([
            'https://pay.pesapal.com/v3/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://pay.pesapal.com/v3/api/Transactions/GetTransactionStatus*' => Http::response([
                'merchant_reference' => 'donation-1', 'currency' => 'UGX',
                'amount' => 10000, 'status_code' => 1,
            ]),
        ]);

        $this->getJson('/api/giving/status/tracking-1')->assertUnauthorized();
        $this->withToken($this->token(User::factory()->create()))
            ->getJson('/api/giving/status/tracking-1')->assertNotFound();
        Http::assertNothingSent();
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'pending']);

        $this->withToken($this->token($owner))->getJson('/api/giving/status/tracking-1')
            ->assertOk()->assertJsonPath('status', 'completed');
        Http::assertSentCount(2);
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'completed']);
    }

    private function configuration(array $environment): array
    {
        $originalServer = $_SERVER;
        $originalEnv = $_ENV;

        try {
            $_SERVER = array_replace($_SERVER, $environment);
            $_ENV = array_replace($_ENV, $environment);

            return (require config_path('haven.php'))['pesapal'];
        } finally {
            $_SERVER = $originalServer;
            $_ENV = $originalEnv;
        }
    }

    private function token(User $user): string
    {
        $token = Str::random(80);
        DB::table('api_tokens')->insert([
            'user_id' => $user->id, 'token' => hash('sha256', $token),
            'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $token;
    }

    private function donation(User $user): void
    {
        DB::table('donations')->insert([
            'id' => 'donation-1', 'user_id' => $user->id, 'amount' => 10000,
            'currency' => 'UGX', 'purpose' => 'General ministry', 'tracking_id' => 'tracking-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
