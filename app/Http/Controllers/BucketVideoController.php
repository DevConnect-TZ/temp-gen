<?php

namespace App\Http\Controllers;

use App\Models\BucketVideo;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BucketVideoController extends Controller
{
    /** Holds fully uploaded videos until they are added to the bucket. */
    private const PENDING_DIRECTORY = 'bucket-uploads';

    private const PENDING_LIFETIME_HOURS = 24;

    /**
     * List bucket videos alongside the upload form.
     */
    public function index(): View
    {
        $videos = BucketVideo::query()
            ->withCount('pages')
            ->latest()
            ->get();

        return view('dashboard.video-bucket.index', ['videos' => $videos]);
    }

    /**
     * Receive a video ahead of the form and confirm every byte arrived,
     * returning the pending path the form submits to add it to the bucket.
     */
    public function uploadVideo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'video' => 'required|file|mimes:mp4,webm,ogv|max:512000',
            'video_size' => 'required|integer|min:1',
        ]);

        $this->deleteStalePendingVideos();

        $disk = Storage::disk('public');
        $videoPath = $request->file('video')->store(self::PENDING_DIRECTORY, 'public');

        if ($videoPath === false || $disk->size($videoPath) !== (int) $validated['video_size']) {
            if ($videoPath !== false) {
                $disk->delete($videoPath);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'The video was not fully uploaded. Please try again.',
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => ['video_path' => $videoPath],
        ]);
    }

    /**
     * Add a new video with its thumbnail and name to the bucket, from either a
     * finished upload (video_path) or a file sent with the form (no JavaScript).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'video' => 'required_without:video_path|file|mimes:mp4,webm,ogv|max:512000',
            'video_path' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->isPendingVideo($value)) {
                    $fail('The uploaded video could not be found. Please choose it again.');
                }
            }],
            'thumbnail' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($request->hasFile('video')) {
            $videoPath = $request->file('video')->store('bucket-videos', 'public');
        } else {
            $videoPath = 'bucket-videos/'.basename($validated['video_path']);

            if (! Storage::disk('public')->move($validated['video_path'], $videoPath)) {
                return back()
                    ->withInput()
                    ->withErrors(['video' => 'The video could not be added to the bucket. Please try again.']);
            }
        }

        BucketVideo::create([
            'name' => $validated['name'],
            'video_path' => $videoPath,
            'thumbnail_path' => $request->file('thumbnail')->store('bucket-thumbnails', 'public'),
        ]);

        return redirect()
            ->route('video-bucket.index')
            ->with('success', 'Video added to the bucket.');
    }

    /**
     * Show the form for editing a bucket video.
     */
    public function edit(BucketVideo $bucketVideo): View
    {
        $bucketVideo->load('pages:id,title,slug');

        return view('dashboard.video-bucket.edit', ['video' => $bucketVideo]);
    }

    /**
     * Rename a bucket video or replace its video or thumbnail file.
     */
    public function update(Request $request, BucketVideo $bucketVideo): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'video' => 'nullable|file|mimes:mp4,webm,ogv|max:512000',
            'thumbnail' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $attributes = ['name' => $validated['name']];
        $replacedPaths = [];

        if ($request->hasFile('video')) {
            $replacedPaths[] = $bucketVideo->video_path;
            $attributes['video_path'] = $request->file('video')->store('bucket-videos', 'public');
        }

        if ($request->hasFile('thumbnail')) {
            $replacedPaths[] = $bucketVideo->thumbnail_path;
            $attributes['thumbnail_path'] = $request->file('thumbnail')->store('bucket-thumbnails', 'public');
        }

        $bucketVideo->update($attributes);
        Storage::disk('public')->delete($replacedPaths);

        return redirect()
            ->route('video-bucket.index')
            ->with('success', 'Bucket video updated.');
    }

    /**
     * Delete a bucket video and its files, removing it from every page that uses it.
     */
    public function destroy(BucketVideo $bucketVideo): RedirectResponse
    {
        $removedFromPages = DB::transaction(function () use ($bucketVideo): int {
            $detachedCount = $bucketVideo->pages()->detach();
            $bucketVideo->delete();

            return $detachedCount;
        });

        Storage::disk('public')->delete([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);

        $message = $removedFromPages > 0
            ? 'Bucket video deleted and removed from '.trans_choice(':count page|:count pages', $removedFromPages).'.'
            : 'Bucket video deleted.';

        return redirect()
            ->route('video-bucket.index')
            ->with('success', $message);
    }

    /**
     * Whether the path is a finished upload still waiting to be added.
     */
    private function isPendingVideo(mixed $videoPath): bool
    {
        return is_string($videoPath)
            && preg_match('/\A'.self::PENDING_DIRECTORY.'\/[a-zA-Z0-9]+\.(mp4|webm|ogv)\z/', $videoPath) === 1
            && Storage::disk('public')->exists($videoPath);
    }

    /**
     * Delete uploads that were never added to the bucket.
     */
    private function deleteStalePendingVideos(): void
    {
        $disk = Storage::disk('public');
        $expiresBefore = now()->subHours(self::PENDING_LIFETIME_HOURS)->getTimestamp();

        foreach ($disk->files(self::PENDING_DIRECTORY) as $pendingPath) {
            if ($disk->lastModified($pendingPath) < $expiresBefore) {
                $disk->delete($pendingPath);
            }
        }
    }
}
