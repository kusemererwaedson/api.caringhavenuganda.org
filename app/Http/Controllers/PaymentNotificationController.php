<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The single Pesapal notification listener. Pesapal is configured with one
 * notification URL, so it serves both giving and counselling payments and
 * decides from the merchant reference which record to verify.
 */
class PaymentNotificationController extends Controller
{
    public function __construct(
        private GivingController $giving,
        private BookingPaymentController $counselling,
    ) {}

    public function ipn(Request $r)
    {
        $data = $r->validate(['OrderTrackingId' => 'required|string|max:100', 'OrderMerchantReference' => 'required|string|max:100']);
        $reference = $data['OrderMerchantReference'];

        if (str_starts_with($reference, 'booking-')) {
            $id = (int) substr($reference, strlen('booking-'));
            abort_unless(DB::table('bookings')->where(['id' => $id, 'tracking_id' => $data['OrderTrackingId']])->exists(), 404);
            $this->counselling->verify($data['OrderTrackingId']);
        } else {
            abort_unless(DB::table('donations')->where(['id' => $reference, 'tracking_id' => $data['OrderTrackingId']])->exists(), 404);
            $this->giving->verify($data['OrderTrackingId']);
        }

        return ['orderNotificationType' => $r->input('OrderNotificationType'), 'orderTrackingId' => $data['OrderTrackingId'], 'orderMerchantReference' => $reference, 'status' => 200];
    }
}
