<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Playlist extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Playlist $playlist) {
            if ($playlist->slug) {
                return;
            }

            $base = Str::limit(Str::slug($playlist->title), 230, '') ?: 'playlist';
            $slug = $base;
            $suffix = 2;
            while (static::where('slug', $slug)->exists()) {
                $slug = $base.'-'.$suffix++;
            }
            $playlist->slug = $slug;
        });
    }

    public function contents(): BelongsToMany
    {
        return $this->belongsToMany(Content::class, 'content_playlist')
            ->withPivot('position')
            ->orderByPivot('position')
            ->orderBy('contents.id');
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }
}
