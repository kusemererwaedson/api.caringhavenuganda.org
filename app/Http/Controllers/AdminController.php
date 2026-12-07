<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Support\CounsellingPackages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function stats()
    {
        return [
            'members' => DB::table('users')->count(),
            'content' => Content::count(),
            'pending_bookings' => DB::table('bookings')->where('status', 'pending')->count(),
            'unpaid_bookings' => DB::table('bookings')->whereIn('payment_status', ['unpaid', 'pending'])->where('amount', '>', 0)->count(),
            'counselling_ugx' => DB::table('bookings')->where('payment_status', 'paid')->where('currency', 'UGX')->sum('amount'),
            'giving_ugx' => DB::table('donations')->where('status', 'completed')->where('currency', 'UGX')->sum('amount'),
        ];
    }

    public function index()
    {
        return Content::latest()->get();
    }

    private function data(Request $r)
    {
        return $r->validate(['type' => 'required|in:devotional,sermon,podcast,event', 'title' => 'required|string|max:255', 'category' => 'required|string|max:100', 'audience' => 'required|in:adult,children,nextgen', 'speaker' => 'nullable|string|max:150', 'excerpt' => 'nullable|string|max:2000', 'body' => 'nullable|string|max:100000', 'scripture' => 'nullable|string|max:255', 'image_url' => 'nullable|url:http,https|max:2048', 'audio_url' => 'nullable|url:http,https|max:2048', 'video_url' => 'nullable|url:http,https|max:2048', 'duration' => 'integer|min:0', 'featured' => 'boolean', 'published_at' => 'nullable|date']);
    }

    public function store(Request $r)
    {
        return response()->json(Content::create($this->data($r)), 201);
    }

    public function update(Request $r, Content $content)
    {
        $content->update($this->data($r));

        return $content;
    }

    public function destroy(Content $content)
    {
        $content->delete();

        return response()->noContent();
    }

    public function bookings()
    {
        return DB::table('bookings')->join('users', 'users.id', '=', 'bookings.user_id')->select('bookings.*', 'users.name', 'users.email', 'users.phone')->orderByDesc('bookings.created_at')->get();
    }

    public function booking(Request $r, int $id)
    {
        $data = $r->validate([
            'status' => 'sometimes|required|in:pending,confirmed,completed,cancelled',
            'payment_status' => 'sometimes|required|in:not_required,unpaid,pending,paid,failed',
            'admin_note' => 'nullable|string|max:3000',
        ]);
        abort_unless(DB::table('bookings')->where('id', $id)->exists(), 404);
        abort_if($data === [], 422, 'Nothing to update.');
        DB::table('bookings')->where('id', $id)->update($data + ['updated_at' => now()]);

        return ['message' => 'Booking updated'];
    }

    public function destroyBooking(int $id)
    {
        abort_unless(DB::table('bookings')->where('id', $id)->exists(), 404);
        DB::table('bookings')->where('id', $id)->delete();

        return response()->noContent();
    }

    public function donations()
    {
        return DB::table('donations')->join('users', 'users.id', '=', 'donations.user_id')->select('donations.*', 'users.name')->orderByDesc('donations.created_at')->get();
    }

    public function packages()
    {
        return ['packages' => CounsellingPackages::all()];
    }

    public function savePackages(Request $r)
    {
        $data = $r->validate([
            'packages' => 'present|array|min:1|max:20',
            'packages.*.name' => 'required|string|max:120|distinct',
            'packages.*.sessions' => 'required|integer|min:1|max:100',
            'packages.*.minutes' => 'nullable|integer|min:5|max:600',
            'packages.*.price_ugx' => 'nullable|integer|min:0|max:100000000',
            'packages.*.compare_at_ugx' => 'nullable|integer|min:1|max:100000000',
            'packages.*.description' => 'nullable|string|max:600',
            'packages.*.active' => 'boolean',
        ], [
            'packages.*.name.distinct' => 'Each package needs a different name.',
            'packages.*.price_ugx.min' => 'A price cannot be negative. Leave it blank for “price on request”.',
        ]);

        // The submitted order is the display order, so it is stored as given.
        $packages = array_map(fn ($package) => CounsellingPackages::normalize($package), $data['packages']);
        abort_if(count($packages) !== count(array_unique(array_column($packages, 'name'))), 422, 'Each package needs a different name.');
        CounsellingPackages::save($packages);

        return ['message' => 'Counselling packages saved.', 'packages' => $packages];
    }

    public function settings(Request $r)
    {
        $data = $r->validate(['about' => 'required|string|max:20000', 'contact_email' => 'required|email', 'contact_phone' => 'nullable|string|max:50', 'live_title' => 'required|string|max:255', 'live_iframe_url' => ['nullable', 'url:https', 'regex:~^https://(customer-[a-zA-Z0-9-]+\.cloudflarestream\.com|iframe\.videodelivery\.net)/[a-zA-Z0-9_-]+(/iframe)?/?$~'], 'live_hls_url' => ['nullable', 'url:https', 'regex:~^https://(customer-[a-zA-Z0-9-]+\.cloudflarestream\.com|videodelivery\.net)/[a-zA-Z0-9_-]+/manifest/video\.m3u8$~'], 'live_schedule' => 'nullable|string|max:10000']);
        foreach ($data as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }

return ['message' => 'Settings saved'];
    }
}
