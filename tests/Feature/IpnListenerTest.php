<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IpnListenerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Http::preventStrayRequests();
        config([
            'haven.pesapal.url' => 'https://payments.example/api',
            'haven.pesapal.key' => 'test-key',
            'haven.pesapal.secret' => 'test-secret',
            'haven.pesapal.ipn_id' => 'test-ipn',
        ]);
    }

    #[DataProvider('listenerRequests')]
    public function test_listener_verifies_with_the_provider_without_authentication_or_csrf(string $method, string $path): void
    {
        $this->donation();
        $this->fakeProvider();
        $payload = [
            'OrderTrackingId' => 'tracking-1',
            'OrderMerchantReference' => 'donation-1',
            'OrderNotificationType' => 'IPNCHANGE',
            'status' => 'failed',
        ];

        // Use query parameters or a form POST as Pesapal does, without cookies or a CSRF token.
        $response = $method === 'GET'
            ? $this->get($path.'?'.http_build_query($payload))
            : $this->post($path, $payload);

        $response->assertOk()->assertExactJson([
            'orderNotificationType' => 'IPNCHANGE',
            'orderTrackingId' => 'tracking-1',
            'orderMerchantReference' => 'donation-1',
            'status' => 200,
        ])->assertHeaderMissing('Set-Cookie');
        $this->assertDatabaseHas('donations', ['id' => 'donation-1', 'status' => 'completed']);
        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET'
            && $request->url() === 'https://payments.example/api/Transactions/GetTransactionStatus?orderTrackingId=tracking-1'
            && $request->hasHeader('Authorization', 'Bearer provider-token'));
        Http::assertSentCount(2);
    }

    #[DataProvider('listenerRequests')]
    public function test_unknown_references_are_rejected_without_provider_calls_or_donation_changes(string $method, string $path): void
    {
        Http::fake();
        $this->donation();
        $before = DB::table('donations')->get()->toArray();

        foreach ([
            ['OrderTrackingId' => 'unknown-tracking', 'OrderMerchantReference' => 'donation-1'],
            ['OrderTrackingId' => 'tracking-1', 'OrderMerchantReference' => 'unknown-donation'],
        ] as $payload) {
            $response = $method === 'GET'
                ? $this->getJson($path.'?'.http_build_query($payload))
                : $this->postJson($path, $payload);
            $response->assertNotFound();
        }

        Http::assertNothingSent();
        $this->assertEquals($before, DB::table('donations')->get()->toArray());
    }

    #[DataProvider('unverifiedPayments')]
    public function test_root_listener_rejects_unverified_payment_details(array $providerStatus): void
    {
        $this->donation();
        $before = DB::table('donations')->get()->toArray();
        $this->fakeProvider($providerStatus);

        $this->postJson('/ipn', [
            'OrderTrackingId' => 'tracking-1',
            'OrderMerchantReference' => 'donation-1',
            'status' => 'completed',
        ])->assertStatus(502);

        Http::assertSentCount(2);
        $this->assertEquals($before, DB::table('donations')->get()->toArray());
    }

    public function test_listeners_use_stateless_api_middleware_and_are_throttled(): void
    {
        Http::fake();
        $router = $this->app['router'];

        foreach (self::listenerRequests() as [$method, $path]) {
            $route = $router->getRoutes()->match(Request::create($path, $method));
            $this->assertContains('api', $route->gatherMiddleware());
            $this->assertContains('throttle:60,1', $route->gatherMiddleware());
            $this->assertNotContains('web', $route->gatherMiddleware());

            $middleware = $router->gatherRouteMiddleware($route);
            $this->assertNotContains(StartSession::class, $middleware);
            $this->assertNotContains(ValidateCsrfToken::class, $middleware);
            $this->assertNotContains(VerifyCsrfToken::class, $middleware);
        }

        Http::assertNothingSent();
    }

    public static function listenerRequests(): array
    {
        return [
            'root GET' => ['GET', '/ipn'],
            'root POST' => ['POST', '/ipn'],
            'existing API GET' => ['GET', '/api/giving/ipn'],
            'existing API POST' => ['POST', '/api/giving/ipn'],
        ];
    }

    public static function unverifiedPayments(): array
    {
        return [
            'amount mismatch' => [['amount' => 1]],
            'currency mismatch' => [['currency' => 'KES']],
            'reference mismatch' => [['merchant_reference' => 'another-donation']],
        ];
    }

    private function fakeProvider(array $status = []): void
    {
        Http::fake([
            'https://payments.example/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://payments.example/api/Transactions/GetTransactionStatus*' => Http::response(array_replace([
                'merchant_reference' => 'donation-1',
                'currency' => 'UGX',
                'amount' => 10000,
                'status_code' => 1,
            ], $status)),
        ]);
    }

    private function donation(): void
    {
        DB::table('donations')->insert([
            'id' => 'donation-1',
            'user_id' => User::factory()->create()->id,
            'amount' => 10000,
            'currency' => 'UGX',
            'purpose' => 'General ministry',
            'tracking_id' => 'tracking-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
