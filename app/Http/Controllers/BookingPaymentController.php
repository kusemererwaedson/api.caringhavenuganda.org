<?php

namespace App\Http\Controllers;

use App\Services\PesapalGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pays for a counselling package. The booking is created unpaid, then the
 * member is sent to Pesapal and the payment is confirmed by the provider
 * through the notification listener or the status check on return.
 */
class BookingPaymentController extends Controller
{
    public function __construct(private PesapalGateway $gateway) {}

    public function store(Request $r, int $id)
    {
        $booking = $this->owned($r, $id);
        abort_if($booking->payment_status === 'paid', 422, 'This counselling package is already paid for.');
        abort_unless($booking->amount !== null && (float) $booking->amount > 0, 422, 'This session request does not need payment.');

        $client = $this->gateway->client('Counselling');
        $this->gateway->ensureIpnRegistration($client, 'Counselling');
        try {
            $order = $this->gateway->order($client, [
                'id' => $this->reference($booking->id),
                'currency' => $booking->currency,
                'amount' => (float) $booking->amount,
                'description' => 'Counselling - '.($booking->package ?: $booking->topic),
                'callback_url' => config('haven.pesapal.counselling_callback_url'),
                'cancellation_url' => config('haven.pesapal.counselling_cancellation_url'),
                'notification_id' => config('haven.pesapal.ipn_id'),
                'billing_address' => $this->gateway->billing($r->user()->toArray()),
            ]);
            DB::table('bookings')->where('id', $booking->id)->update([
                'tracking_id' => $order['order_tracking_id'],
                'payment_status' => 'pending',
                'updated_at' => now(),
            ]);

            return ['id' => $booking->id, 'redirect_url' => $order['redirect_url']];
        } catch (\Throwable $e) {
            DB::table('bookings')->where('id', $booking->id)->update(['payment_status' => 'failed', 'updated_at' => now()]);
            throw $e;
        }
    }

    public function status(Request $r, string $tracking)
    {
        abort_unless(DB::table('bookings')->where(['tracking_id' => $tracking, 'user_id' => $r->user()->id])->exists(), 404);

        return ['payment_status' => $this->verify($tracking)];
    }

    public function callback(Request $r)
    {
        $validator = validator($r->query(), ['OrderTrackingId' => 'nullable|string|max:100']);
        abort_if($validator->fails(), 422, 'Invalid payment reference.');
        $query = http_build_query(array_filter($validator->validated()), '', '&', PHP_QUERY_RFC3986);

        // The signed-in counselling page verifies this reference through the status API.
        return redirect()->away(rtrim(config('haven.web_url'), '/').'/counselling'.($query ? '?'.$query : ''));
    }

    public function cancelled()
    {
        // A browser redirect cannot establish a payment's status.
        return redirect()->away(rtrim(config('haven.web_url'), '/').'/counselling');
    }

    /**
     * Confirm the payment with the provider before trusting it. Also used by
     * the notification listener, so it is public.
     */
    public function verify(string $tracking): string
    {
        $booking = DB::table('bookings')->where('tracking_id', $tracking)->first();
        abort_unless($booking, 404);
        $status = $this->gateway->transaction($tracking, 'Counselling');
        abort_unless(
            ($status['merchant_reference'] ?? null) === $this->reference($booking->id)
            && strtoupper((string) ($status['currency'] ?? '')) === strtoupper((string) $booking->currency)
            && abs((float) ($status['amount'] ?? 0) - (float) $booking->amount) < 0.01,
            502,
            'Payment details could not be verified.'
        );
        $state = match ((int) ($status['status_code'] ?? 0)) {
            1 => 'paid',2 => 'failed',3 => 'failed',default => 'pending'
        };
        DB::table('bookings')->where('id', $booking->id)->update(['payment_status' => $state, 'updated_at' => now()]);

        return $state;
    }

    public static function reference(int|string $id): string
    {
        return 'booking-'.$id;
    }

    private function owned(Request $r, int $id): object
    {
        $booking = DB::table('bookings')->where(['id' => $id, 'user_id' => $r->user()->id])->first();
        abort_unless($booking, 404);

        return $booking;
    }
}
