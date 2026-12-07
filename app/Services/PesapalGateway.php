<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class PesapalGateway
{
    /**
     * An authenticated Pesapal client. $subject names the feature in errors so
     * giving and counselling can report themselves accurately.
     */
    public function client(string $subject = 'Giving'): PendingRequest
    {
        abort_unless(config('haven.pesapal.key') && config('haven.pesapal.secret') && config('haven.pesapal.ipn_id'), 503, $subject.' is not configured yet. Please contact Caring Haven.');
        $auth = Http::timeout(20)->acceptJson()->post(config('haven.pesapal.url').'/Auth/RequestToken', ['consumer_key' => config('haven.pesapal.key'), 'consumer_secret' => config('haven.pesapal.secret')])->throw()->json();
        abort_unless(! empty($auth['token']), 502, 'Payment provider authentication failed.');

        return Http::timeout(25)->acceptJson()->withToken($auth['token']);
    }

    public function ensureIpnRegistration(PendingRequest $client, string $subject = 'Giving'): void
    {
        $unavailable = 'Payment notification configuration could not be verified. Please try again later.';
        try {
            $response = $client->get(config('haven.pesapal.url').'/URLSetup/GetIpnList');
        } catch (ConnectionException) {
            abort(503, $unavailable);
        }

        $registrations = $response->json();
        abort_unless($response->successful() && is_array($registrations) && array_is_list($registrations), 503, $unavailable);
        $registration = collect($registrations)->first(fn ($item) => is_array($item)
            && ($item['ipn_id'] ?? null) === config('haven.pesapal.ipn_id'));
        if ($registration) {
            abort_unless(empty($registration['error']) && (string) ($registration['status'] ?? '') === '200', 503, $unavailable);
        }

        abort_unless(config('haven.pesapal.ipn_url') && ($registration['url'] ?? null) === config('haven.pesapal.ipn_url'),
            503, $subject.' is unavailable because payment notifications are not configured for Caring Haven. Please contact Caring Haven.');
    }

    /**
     * Submit an order and return the provider response, rejecting anything that
     * does not come back with a genuine Pesapal checkout URL.
     */
    public function order(PendingRequest $client, array $order): array
    {
        $response = $client->post(config('haven.pesapal.url').'/Transactions/SubmitOrderRequest', $order)->throw()->json();
        abort_unless(! empty($response['order_tracking_id']) && ! empty($response['redirect_url']), 502, 'Could not start payment.');
        $host = parse_url($response['redirect_url'], PHP_URL_HOST);
        abort_unless(in_array($host, ['pay.pesapal.com', 'cybqa.pesapal.com']) && parse_url($response['redirect_url'], PHP_URL_SCHEME) === 'https', 502, 'Invalid payment URL.');

        return $response;
    }

    public function transaction(string $tracking, string $subject = 'Giving'): array
    {
        return $this->client($subject)->get(config('haven.pesapal.url').'/Transactions/GetTransactionStatus', ['orderTrackingId' => $tracking])->throw()->json();
    }

    /**
     * Build the billing block Pesapal expects from a member.
     */
    public function billing(array $payer): array
    {
        $name = trim((string) ($payer['name'] ?? '')) ?: 'Caring Haven Member';
        $parts = preg_split('/\s+/', $name) ?: [$name];
        $first = array_shift($parts) ?: 'Member';

        return [
            'email_address' => $payer['email'] ?? 'member@caringhavenuganda.org',
            'phone_number' => (string) ($payer['phone'] ?? ''),
            'first_name' => $first,
            'last_name' => $parts ? implode(' ', $parts) : $first,
            'country_code' => config('haven.pesapal.country_code'),
        ];
    }
}
