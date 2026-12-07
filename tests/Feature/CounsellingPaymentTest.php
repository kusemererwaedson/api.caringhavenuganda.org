<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\CounsellingPackages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CounsellingPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'haven.pesapal.url' => 'https://payments.example/api',
            'haven.pesapal.key' => 'test-key',
            'haven.pesapal.secret' => 'test-secret',
            'haven.pesapal.ipn_id' => 'test-ipn',
            'haven.pesapal.ipn_url' => 'https://api.haven.example/api/giving/ipn',
            'haven.pesapal.currency' => 'UGX',
            'haven.pesapal.counselling_callback_url' => 'https://api.haven.example/response-page/counselling',
            'haven.pesapal.counselling_cancellation_url' => 'https://api.haven.example/payment/cancelled/counselling',
            'haven.web_url' => 'https://haven.example',
        ]);
        CounsellingPackages::save([
            ['name' => 'Single Session', 'sessions' => 1, 'minutes' => 50, 'price_ugx' => 50000, 'compare_at_ugx' => null, 'description' => '', 'active' => true],
            ['name' => 'Prayer Support', 'sessions' => 1, 'price_ugx' => null, 'active' => true],
            ['name' => 'Retreat Package', 'sessions' => 3, 'price_ugx' => 120000, 'active' => false],
        ]);
    }

    private function member(): array
    {
        $email = 'member'.uniqid().'@example.com';
        $response = $this->postJson('/api/register', ['name' => 'Test Member', 'email' => $email, 'password' => 'test-password-123'])->assertCreated();

        return [$response->json('token'), User::where('email', $email)->first()];
    }

    private function booking(string $token, string $package = 'Single Session')
    {
        return $this->withToken($token)->postJson('/api/bookings', [
            'topic' => 'Faith', 'package' => $package, 'mode' => 'online',
            'requested_at' => now()->addDay()->toIso8601String(), 'message' => 'Private note',
        ]);
    }

    public function test_package_price_becomes_the_booking_amount_and_unpriced_packages_need_no_payment(): void
    {
        [$token] = $this->member();
        $this->booking($token)->assertCreated()
            ->assertJsonPath('package', 'Single Session')
            ->assertJsonPath('amount', 50000)
            ->assertJsonPath('payment_status', 'unpaid');

        // A package with no price is "price on request": no payment is demanded.
        $this->booking($token, 'Prayer Support')->assertCreated()
            ->assertJsonPath('amount', null)
            ->assertJsonPath('payment_status', 'not_required');

        // A withdrawn package is ignored even if the client sends its name.
        $this->booking($token, 'Retreat Package')->assertCreated()
            ->assertJsonPath('package', null)
            ->assertJsonPath('amount', null);
    }

    public function test_paying_a_package_uses_the_provider_and_only_marks_paid_once_verified(): void
    {
        [$token, $user] = $this->member();
        $id = $this->booking($token)->json('id');

        Http::fake([
            'https://payments.example/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://payments.example/api/URLSetup/GetIpnList' => Http::response([
                ['ipn_id' => 'test-ipn', 'url' => 'https://api.haven.example/api/giving/ipn', 'error' => null, 'status' => '200'],
            ]),
            'https://payments.example/api/Transactions/SubmitOrderRequest' => Http::response([
                'order_tracking_id' => 'booking-tracking',
                'redirect_url' => 'https://pay.pesapal.com/checkout/1',
            ]),
            // First answer is underpaid, the second one matches the booking.
            'https://payments.example/api/Transactions/GetTransactionStatus*' => Http::sequence()
                ->push(['merchant_reference' => 'booking-'.$id, 'currency' => 'UGX', 'amount' => 1000, 'status_code' => 1])
                ->push(['merchant_reference' => 'booking-'.$id, 'currency' => 'UGX', 'amount' => 50000, 'status_code' => 1]),
        ]);

        $checkout = $this->withToken($token)->postJson('/api/bookings/'.$id.'/pay')->assertOk();
        $this->assertSame('https://pay.pesapal.com/checkout/1', $checkout->json('redirect_url'));
        $this->assertDatabaseHas('bookings', ['id' => $id, 'amount' => 50000, 'payment_status' => 'pending', 'tracking_id' => 'booking-tracking']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://payments.example/api/Transactions/SubmitOrderRequest'
            && $request['id'] === 'booking-'.$id
            && $request['amount'] == 50000
            && $request['currency'] === 'UGX'
            && $request['callback_url'] === 'https://api.haven.example/response-page/counselling'
            && $request['notification_id'] === 'test-ipn'
            && $request['billing_address']['email_address'] === $user->email);

        // A provider answer that does not match the booking must not mark it paid.
        $this->withToken($token)->getJson('/api/bookings/payment/status/booking-tracking')->assertStatus(502);
        $this->assertDatabaseHas('bookings', ['id' => $id, 'payment_status' => 'pending']);

        $this->withToken($token)->getJson('/api/bookings/payment/status/booking-tracking')->assertOk()->assertJsonPath('payment_status', 'paid');
        $this->assertDatabaseHas('bookings', ['id' => $id, 'payment_status' => 'paid']);
        // The member's list carries the reference so a client can re-verify a pending payment.
        $this->withToken($token)->getJson('/api/bookings')->assertJsonPath('0.payment_status', 'paid')->assertJsonPath('0.tracking_id', 'booking-tracking');

        // Paying twice is refused.
        $this->withToken($token)->postJson('/api/bookings/'.$id.'/pay')->assertStatus(422);
    }

    public function test_payments_are_private_and_the_listener_marks_a_counselling_booking_paid(): void
    {
        [$token] = $this->member();
        $id = $this->booking($token)->json('id');
        $this->booking($token, 'Prayer Support');
        $other = $this->member()[0];

        $this->withToken($other)->getJson('/api/bookings/payment/status/booking-tracking')->assertNotFound();
        $this->withToken($other)->postJson('/api/bookings/'.$id.'/pay')->assertNotFound();
        config(['haven.pesapal.key' => null]);
        $this->withToken($token)->postJson('/api/bookings/'.$id.'/pay')->assertStatus(503);
        $this->assertDatabaseHas('bookings', ['id' => $id, 'payment_status' => 'unpaid']);
        config(['haven.pesapal.key' => 'test-key']);

        DB::table('bookings')->where('id', $id)->update(['tracking_id' => 'booking-tracking']);
        Http::fake([
            'https://payments.example/api/Auth/RequestToken' => Http::response(['token' => 'provider-token']),
            'https://payments.example/api/Transactions/GetTransactionStatus*' => Http::response([
                'merchant_reference' => 'booking-'.$id, 'currency' => 'UGX', 'amount' => 50000, 'status_code' => 1,
            ]),
        ]);
        $this->postJson('/ipn', ['OrderTrackingId' => 'booking-tracking', 'OrderMerchantReference' => 'booking-'.$id, 'OrderNotificationType' => 'IPNCHANGE'])
            ->assertOk()
            ->assertJsonPath('orderMerchantReference', 'booking-'.$id);
        $this->assertDatabaseHas('bookings', ['id' => $id, 'payment_status' => 'paid']);

        $this->postJson('/ipn', ['OrderTrackingId' => 'unknown', 'OrderMerchantReference' => 'booking-'.$id])->assertNotFound();
    }

    public function test_an_admin_can_price_packages_and_settle_a_booking_manually(): void
    {
        [$token] = $this->member();
        $id = $this->booking($token)->json('id');
        [$admin, $adminUser] = $this->member();
        $adminUser->forceFill(['is_admin' => true])->save();

        $this->withToken($token)->getJson('/api/admin/bookings')->assertForbidden();
        $this->withToken($admin)->getJson('/api/admin/bookings')->assertOk()->assertJsonCount(1);
        $this->withToken($admin)->patchJson('/api/admin/bookings/'.$id, ['payment_status' => 'paid'])->assertOk();
        $this->assertDatabaseHas('bookings', ['id' => $id, 'payment_status' => 'paid']);

        // The revenue shows on the dashboard, and the booking can be removed.
        $this->withToken($admin)->getJson('/api/admin/stats')->assertOk()->assertJsonPath('counselling_ugx', 50000);
        $this->withToken($admin)->deleteJson('/api/admin/bookings/'.$id)->assertNoContent();
        $this->assertDatabaseCount('bookings', 0);
    }
}
