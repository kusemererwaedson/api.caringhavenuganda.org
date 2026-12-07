<?php

namespace App\Http\Controllers;

use App\Services\PesapalGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GivingController extends Controller
{
    public function __construct(private PesapalGateway $gateway) {}

    public function index(Request $r)
    {
        return DB::table('donations')->where('user_id', $r->user()->id)->latest()->get();
    }

    public function store(Request $r)
    {
        $data = $r->validate(['amount' => 'required|numeric|min:1000|max:100000000', 'purpose' => 'required|in:General ministry,Community outreach,Media ministry']);
        $client = $this->gateway->client();
        $this->gateway->ensureIpnRegistration($client);
        $id = (string) Str::uuid();
        $currency = config('haven.pesapal.currency');
        DB::table('donations')->insert($data + ['id' => $id, 'user_id' => $r->user()->id, 'currency' => $currency, 'created_at' => now(), 'updated_at' => now()]);
        try {
            $order = $this->gateway->order($client, [
                'id' => $id,
                'currency' => $currency,
                'amount' => (float) $data['amount'],
                'description' => $data['purpose'],
                'callback_url' => config('haven.pesapal.callback_url'),
                'cancellation_url' => config('haven.pesapal.cancellation_url'),
                'notification_id' => config('haven.pesapal.ipn_id'),
                'billing_address' => [
                    'email_address' => $r->user()->email,
                    'first_name' => $r->user()->name,
                    'country_code' => config('haven.pesapal.country_code'),
                ],
            ]);
            DB::table('donations')->where('id', $id)->update(['tracking_id' => $order['order_tracking_id']]);

            return ['id' => $id, 'redirect_url' => $order['redirect_url']];
        } catch (\Throwable $e) {
            DB::table('donations')->where('id', $id)->update(['status' => 'failed']);
            throw $e;
        }
    }

    /**
     * Confirm a donation with the provider before trusting it. Also used by the
     * notification listener, so it is public.
     */
    public function verify(string $tracking): string
    {
        $donation = DB::table('donations')->where('tracking_id', $tracking)->first();
        abort_unless($donation, 404);
        $status = $this->gateway->transaction($tracking);
        abort_unless(($status['merchant_reference'] ?? null) === $donation->id && strtoupper($status['currency'] ?? '') === $donation->currency && abs((float) ($status['amount'] ?? 0) - (float) $donation->amount) < 0.01, 502, 'Payment details could not be verified.');
        $state = match ((int) ($status['status_code'] ?? 0)) {
            1 => 'completed',2 => 'failed',3 => 'reversed',default => 'pending'
        };
        DB::table('donations')->where('id', $donation->id)->update(['status' => $state, 'updated_at' => now()]);

        return $state;
    }

    public function status(Request $r, string $tracking)
    {
        abort_unless(DB::table('donations')->where(['tracking_id' => $tracking, 'user_id' => $r->user()->id])->exists(), 404);

        return ['status' => $this->verify($tracking)];
    }

    public function callback(Request $r)
    {
        $validator = validator($r->query(), ['OrderTrackingId' => 'nullable|string|max:100']);
        abort_if($validator->fails(), 422, 'Invalid payment reference.');
        $query = http_build_query(array_filter($validator->validated()), '', '&', PHP_QUERY_RFC3986);

        // The signed-in giving page verifies this reference through the status API.
        return redirect()->away(rtrim(config('haven.web_url'), '/').'/giving'.($query ? '?'.$query : ''));
    }

    public function cancelled()
    {
        // A browser redirect cannot establish a payment's status.
        return redirect()->away(rtrim(config('haven.web_url'), '/').'/giving');
    }
}
