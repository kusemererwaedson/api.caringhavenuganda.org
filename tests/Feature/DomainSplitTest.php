<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainSplitTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.caringhavenuganda.org';

    private const WEB = 'https://app.caringhavenuganda.org';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Http::preventStrayRequests();
        config([
            'app.url' => self::API,
            'haven.web_url' => self::WEB.'/',
            'haven.pesapal.url' => 'https://pay.pesapal.com/v3/api',
            'haven.pesapal.key' => 'test-key',
            'haven.pesapal.secret' => 'test-secret',
            'haven.pesapal.ipn_id' => 'split-api-ipn',
            'haven.pesapal.ipn_url' => self::API.'/ipn',
            'haven.pesapal.callback_url' => self::API.'/response-page',
            'haven.pesapal.cancellation_url' => self::API.'/payment/cancelled',
            'haven.pesapal.currency' => 'UGX',
            'haven.pesapal.country_code' => 'UG',
            'cors' => $this->configuration('cors', [
                'CORS_ALLOWED_ORIGINS' => 'http://localhost:5173,http://127.0.0.1:5173,'.self::WEB,
            ]),
        ]);
    }

    public function test_payment_url_defaults_use_api_origin_and_browser_returns_use_web_origin(): void
    {
        $configuration = $this->configuration('haven', [
            'APP_URL' => self::API.'/',
            'WEB_URL' => self::WEB,
        ], ['PESAPAL_IPN_URL', 'PESAPAL_CALLBACK_URL', 'PESAPAL_CANCELLATION_URL']);

        $this->assertSame(self::WEB, $configuration['web_url']);
        $this->assertSame(self::API.'/ipn', $configuration['pesapal']['ipn_url']);
        $this->assertSame(self::API.'/response-page', $configuration['pesapal']['callback_url']);
        $this->assertSame(self::API.'/payment/cancelled', $configuration['pesapal']['cancellation_url']);
    }

    #[DataProvider('allowedOrigins')]
    public function test_api_allows_the_exact_frontend_and_local_development_origins(string $origin): void
    {
        $this->withHeader('Origin', $origin)->getJson(self::API.'/api/health')
            ->assertOk()->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeaderMissing('Access-Control-Allow-Credentials');

        $this->withHeaders([
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ])->options(self::API.'/api/giving')
            ->assertNoContent()->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Methods', 'POST')
            ->assertHeader('Access-Control-Allow-Headers', 'authorization,content-type');
    }

    #[DataProvider('disallowedOrigins')]
    public function test_api_does_not_grant_browser_access_to_old_or_unrelated_origins(string $origin): void
    {
        // CORS denies browser access by omitting permission headers, while a
        // public endpoint remains accessible to ordinary non-browser clients.
        $this->withHeader('Origin', $origin)->getJson(self::API.'/api/health')
            ->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->withHeaders([
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization,content-type',
        ])->options(self::API.'/api/giving')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_api_callback_and_cancellation_redirect_to_the_frontend_without_trusting_return_parameters(): void
    {
        Http::fake();
        $this->get(self::API.'/response-page?'.http_build_query([
            'OrderTrackingId' => 'split-tracking',
            'redirect_url' => 'https://caringhavenuganda.org/giving',
            'return_url' => 'https://attacker.example',
            'status' => 'completed',
        ]))->assertRedirect(self::WEB.'/giving?OrderTrackingId=split-tracking');
        $this->get(self::API.'/response-page')->assertRedirect(self::WEB.'/giving');
        $this->get(self::API.'/payment/cancelled?OrderTrackingId=split-tracking&redirect_url=https://attacker.example')
            ->assertRedirect(self::WEB.'/giving');

        Http::assertNothingSent();
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_checkout_sends_api_return_urls_and_the_notification_id_registered_for_api_ipn(): void
    {
        $this->fakeCheckout(self::API.'/ipn');
        $response = $this->withToken($this->token())->postJson(self::API.'/api/giving', [
            'amount' => 10000,
            'purpose' => 'General ministry',
        ])->assertOk();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://pay.pesapal.com/v3/api/URLSetup/GetIpnList');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://pay.pesapal.com/v3/api/Transactions/SubmitOrderRequest'
            && $request['id'] === $response->json('id')
            && $request['callback_url'] === self::API.'/response-page'
            && $request['cancellation_url'] === self::API.'/payment/cancelled'
            && $request['notification_id'] === 'split-api-ipn');
        Http::assertSentCount(3);
        $this->assertDatabaseHas('donations', [
            'id' => $response->json('id'),
            'tracking_id' => 'split-tracking',
            'status' => 'pending',
        ]);
    }

    public function test_checkout_rejects_an_ipn_registration_pointing_to_the_react_host(): void
    {
        $this->fakeCheckout(self::WEB.'/ipn');
        $this->withToken($this->token())->postJson(self::API.'/api/giving', [
            'amount' => 10000,
            'purpose' => 'General ministry',
        ])->assertStatus(503);

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/Transactions/SubmitOrderRequest'));
        Http::assertSentCount(2);
        $this->assertDatabaseCount('donations', 0);
    }

    public static function allowedOrigins(): array
    {
        return [
            'React application' => [self::WEB],
            'localhost development' => ['http://localhost:5173'],
            'loopback development' => ['http://127.0.0.1:5173'],
        ];
    }

    public static function disallowedOrigins(): array
    {
        return [
            'previous combined app host' => ['https://www.app.caringhavenuganda.org'],
            'old root website' => ['https://caringhavenuganda.org'],
            'old www website' => ['https://www.caringhavenuganda.org'],
            'unrelated website' => ['https://another.example'],
            'lookalike frontend' => ['https://app.caringhavenuganda.org.attacker.example'],
            'insecure frontend' => ['http://app.caringhavenuganda.org'],
        ];
    }

    private function fakeCheckout(string $registeredIpn): void
    {
        Http::fake([
            'https://pay.pesapal.com/v3/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://pay.pesapal.com/v3/api/URLSetup/GetIpnList' => Http::response([
                ['ipn_id' => 'split-api-ipn', 'url' => $registeredIpn, 'error' => null, 'status' => '200'],
            ]),
            'https://pay.pesapal.com/v3/api/Transactions/SubmitOrderRequest' => Http::response([
                'order_tracking_id' => 'split-tracking',
                'redirect_url' => 'https://pay.pesapal.com/checkout/split-tracking',
            ]),
        ]);
    }

    private function token(): string
    {
        $token = Str::random(64);
        DB::table('api_tokens')->insert([
            'user_id' => User::factory()->create()->id,
            'token' => hash('sha256', $token),
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $token;
    }

    private function configuration(string $file, array $environment, array $absent = []): array
    {
        $originalServer = $_SERVER;
        $originalEnv = $_ENV;
        $originalProcess = [];

        try {
            $_SERVER = array_replace($_SERVER, $environment);
            $_ENV = array_replace($_ENV, $environment);
            foreach ($absent as $key) {
                $originalProcess[$key] = getenv($key);
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);
            }

            return require config_path($file.'.php');
        } finally {
            $_SERVER = $originalServer;
            $_ENV = $originalEnv;
            foreach ($originalProcess as $key => $value) {
                putenv($value === false ? $key : $key.'='.$value);
            }
        }
    }
}
