<?php

namespace App\Models;

use Database\Factories\BucketVideoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * A reusable video (with thumbnail and name) uploaded once by the admin
 * and shared by any number of gallery pages (templates 7, 8 and 9).
 */
class BucketVideo extends Model
{
    /** @use HasFactory<BucketVideoFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'video_path',
        'thumbnail_path',
    ];

    /**
     * Gallery pages that show this video.
     */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class)->withPivot('position')->withTimestamps();
    }

    public function getThumbnailUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->thumbnail_path);
    }

    public function getVideoUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->video_path);
    }
}
