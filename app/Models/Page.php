<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Page extends Model
{
    protected $fillable = [
        'title',
        'account_name',
        'slug',
        'template',
        'price',
        'payment_gateway',
        'payment_delay',
        'video_path',
        'videos',
        'thumbnails',
        'video_titles',
        'is_active',
        'pesalink_account_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'price' => 'decimal:2',
            'payment_delay' => 'integer',
            'videos' => 'array',
            'thumbnails' => 'array',
            'video_titles' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function pesalinkAccount()
    {
        return $this->belongsTo(PesaLinkAccount::class, 'pesalink_account_id');
    }

    /**
     * Shared bucket videos shown by gallery templates (7, 8 and 9), in display order.
     */
    public function bucketVideos(): BelongsToMany
    {
        return $this->belongsToMany(BucketVideo::class)
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }

    /**
     * Whether this page shows videos picked from the shared video bucket.
     */
    public function usesVideoBucket(): bool
    {
        return $this->bucketVideos->isNotEmpty();
    }

    /**
     * Video paths to show, from the video bucket or else the page's own uploads.
     *
     * @return array<int, string|null>
     */
    public function galleryVideoPaths(): array
    {
        if ($this->usesVideoBucket()) {
            return $this->bucketVideos->pluck('video_path')->all();
        }

        return $this->videos ?: [];
    }

    /**
     * Thumbnail paths aligned with galleryVideoPaths().
     *
     * @return array<int, string|null>
     */
    public function galleryThumbnailPaths(): array
    {
        if ($this->usesVideoBucket()) {
            return $this->bucketVideos->pluck('thumbnail_path')->all();
        }

        return $this->thumbnails ?: [];
    }

    /**
     * Video titles aligned with galleryVideoPaths().
     *
     * @return array<int, string|null>
     */
    public function galleryVideoTitles(): array
    {
        if ($this->usesVideoBucket()) {
            return $this->bucketVideos->pluck('name')->all();
        }

        return $this->video_titles ?: [];
    }
}
