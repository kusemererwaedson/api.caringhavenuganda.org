<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class UploadController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['file' => 'required|file|max:102400|mimes:jpg,jpeg,png,webp,mp3,m4a,wav,ogg,mp4,webm']);
        $disk = config('filesystems.media_disk', 'public');
        if ($disk === 'r2') {
            foreach (['key', 'secret', 'bucket', 'endpoint', 'url'] as $setting) {
                abort_unless(filled(config('filesystems.disks.r2.'.$setting)), 503,
                    'Haven R2 storage is not configured yet. Add its credentials and public URL in the backend settings.');
            }
        }

        try {
            $path = $request->file('file')->store('media', $disk);
            abort_unless($path, 502, 'Media storage is unavailable. Please try again.');
            $url = Storage::disk($disk)->url($path);
        } catch (\League\Flysystem\FilesystemException $exception) {
            // Provider exceptions may contain signed URLs or authentication details.
            abort(502, 'Media storage is unavailable. Check the configured bucket access.');
        }

        return response()->json(['url' => url($url)], 201);
    }
}
