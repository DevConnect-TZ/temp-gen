<?php

namespace App\Http\Controllers;

use App\Models\BucketVideo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BucketVideoController extends Controller
{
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
     * Upload a new video with its thumbnail and name into the bucket.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'video' => 'required|file|mimes:mp4,webm,ogv|max:512000',
            'thumbnail' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        BucketVideo::create([
            'name' => $validated['name'],
            'video_path' => $request->file('video')->store('bucket-videos', 'public'),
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
     * Delete a bucket video and its files, unless a page still uses it.
     */
    public function destroy(BucketVideo $bucketVideo): RedirectResponse
    {
        $pageTitles = $bucketVideo->pages()->pluck('title');

        if ($pageTitles->isNotEmpty()) {
            return redirect()
                ->route('video-bucket.index')
                ->withErrors(['bucket_video' => 'This video is still used by: '.$pageTitles->implode(', ').'. Remove it from those pages first.']);
        }

        Storage::disk('public')->delete([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
        $bucketVideo->delete();

        return redirect()
            ->route('video-bucket.index')
            ->with('success', 'Bucket video deleted.');
    }
}
