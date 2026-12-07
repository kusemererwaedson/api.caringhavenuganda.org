<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Support\CounsellingPackages;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContentController extends Controller
{
    public function index(Request $r)
    {
        $q = Content::published();
        foreach (['type', 'category', 'audience'] as $key) {
            if ($r->filled($key)) {
                $q->where($key, $r->input($key));
            }
        } if ($r->filled('search')) {
            $q->where(fn ($q) => $q->where('title', 'like', '%'.$r->input('search').'%')->orWhere('speaker', 'like', '%'.$r->input('search').'%'));
        }

return $q->orderByDesc('published_at')->paginate(50);
    }

    public function show(Content $content)
    {
        abort_unless($content->published_at && $content->published_at->lte(now()), 404);

        return $content;
    }

    public function settings()
    {
        $settings = DB::table('settings')->pluck('value', 'key');
        $settings['counselling_packages'] = CounsellingPackages::active();

        return $settings;
    }

    public function favorites(Request $r)
    {
        return Content::published()->whereIn('id', DB::table('favorites')->where('user_id', $r->user()->id)->select('content_id'))->get();
    }

    public function favorite(Request $r, Content $content)
    {
        $this->show($content);
        DB::table('favorites')->insertOrIgnore(['user_id' => $r->user()->id, 'content_id' => $content->id]);

        return ['saved' => true];
    }

    public function unfavorite(Request $r, Content $content)
    {
        DB::table('favorites')->where(['user_id' => $r->user()->id, 'content_id' => $content->id])->delete();

        return ['saved' => false];
    }

    public function bookings(Request $r)
    {
        return DB::table('bookings')->where('user_id', $r->user()->id)->latest()->get(['id', 'topic', 'package', 'amount', 'currency', 'payment_status', 'tracking_id', 'mode', 'requested_at', 'status', 'created_at']);
    }

    public function book(Request $r)
    {
        $data = $r->validate(['topic' => 'required|string|max:100', 'package' => 'nullable|string|max:120', 'mode' => 'required|in:online,in-person,phone', 'requested_at' => 'required|date|after:now', 'message' => 'nullable|string|max:3000']);
        $package = CounsellingPackages::find($data['package'] ?? null);
        if ($package && ! $package['active']) {
            $package = null;
        }
        $amount = $package['price_ugx'] ?? null;
        $needsPayment = $amount !== null && $amount > 0;
        $currency = config('haven.pesapal.currency');
        unset($data['package']);
        $data['requested_at'] = Carbon::parse($data['requested_at'])->utc()->format('Y-m-d H:i:s');
        $id = DB::table('bookings')->insertGetId($data + [
            'user_id' => $r->user()->id,
            'package' => $package['name'] ?? null,
            'amount' => $amount,
            'currency' => $currency,
            'payment_status' => $needsPayment ? 'unpaid' : 'not_required',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'id' => $id,
            'status' => 'pending',
            'package' => $package['name'] ?? null,
            'amount' => $amount,
            'currency' => $currency,
            'payment_status' => $needsPayment ? 'unpaid' : 'not_required',
            'message' => $needsPayment
                ? 'Your request has been received. Complete the package payment and our team will confirm your sessions.'
                : 'Your request has been received. Our team will confirm availability.',
        ], 201);
    }
}
