@extends('layouts.app')

@section('title', 'Video Bucket')
@section('page_title', 'Video Bucket')

@section('content')
<div class="space-y-8">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Video Bucket</h1>
        <p class="mt-1 text-sm text-gray-600">Upload each video once, then pick it on any BongoConnection, Video Zetu or Kutombana XXX page.</p>
    </div>

    @if ($message = session('success'))
        <div class="p-4 bg-green-50 border border-green-200 rounded-lg">
            <p class="text-green-800 text-sm font-medium">{{ $message }}</p>
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg">
            <ul class="text-red-700 text-sm space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('video-bucket.store') }}" enctype="multipart/form-data" id="addBucketVideoForm" class="bg-white rounded-xl shadow-sm p-6 border border-gray-200 space-y-6">
        @csrf

        <div>
            <h2 class="text-lg font-bold text-gray-900">Add Video</h2>
            <p class="text-sm text-gray-600 mt-1">A name, a video (MP4, WebM or OGV up to 500MB) and a thumbnail (JPG, PNG or WebP up to 5MB) are all required. The video starts uploading as soon as you choose it, and can be added once it is fully uploaded.</p>
        </div>

        <div>
            <label for="name" class="block text-sm font-medium text-gray-900 mb-2">Video Name</label>
            <input
                type="text"
                id="name"
                name="name"
                value="{{ old('name') }}"
                maxlength="120"
                class="w-full px-4 py-3 border {{ $errors->has('name') ? 'border-red-500' : 'border-gray-300' }} rounded-lg text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                placeholder="Shown as the video title on pages"
                required
            >
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
                <label for="video" class="block text-sm font-medium text-gray-900 mb-2">Video File</label>
                <input
                    type="file"
                    id="video"
                    name="video"
                    accept="video/mp4,video/webm,video/ogg"
                    class="block w-full text-sm text-gray-700 file:mr-4 file:py-3 file:px-4 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-medium hover:file:bg-indigo-100"
                    required
                >
            </div>

            <div>
                <label for="thumbnail" class="block text-sm font-medium text-gray-900 mb-2">Thumbnail Image</label>
                <input
                    type="file"
                    id="thumbnail"
                    name="thumbnail"
                    accept="image/jpeg,image/png,image/webp"
                    class="block w-full text-sm text-gray-700 file:mr-4 file:py-3 file:px-4 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-medium hover:file:bg-indigo-100"
                    required
                >
            </div>
        </div>

        <input type="hidden" id="uploadedVideoPath" name="video_path" value="{{ $errors->hasAny(['video', 'video_path']) ? '' : old('video_path') }}" autocomplete="off">

        @include('dashboard.video-bucket.partials.upload-progress')

        <div class="flex justify-end">
            <button type="submit" class="disabled:opacity-40 disabled:cursor-not-allowed px-5 py-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-medium transition">
                Add to Bucket
            </button>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
            <h2 class="text-lg font-bold text-gray-900">Bucket Videos</h2>
            <p class="text-sm text-gray-600">Total: <span class="font-medium">{{ $videos->count() }}</span></p>
        </div>

        @if ($videos->isEmpty())
            <div class="px-6 py-12 text-center text-gray-600">
                <p class="text-base font-medium">The bucket is empty.</p>
                <p class="text-sm mt-1">Add your first video above.</p>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 p-6">
                @foreach ($videos as $video)
                    <div class="border border-gray-200 rounded-lg overflow-hidden flex flex-col">
                        <img src="{{ $video->thumbnail_url }}" alt="{{ $video->name }}" class="w-full aspect-video object-cover bg-gray-900" loading="lazy">
                        <div class="p-4 flex-1 flex flex-col gap-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-900 break-words">{{ $video->name }}</p>
                                <p class="text-xs text-gray-600 mt-1">
                                    Used by {{ $video->pages_count }} {{ Str::plural('page', $video->pages_count) }} · Added {{ $video->created_at->format('M d, Y') }}
                                </p>
                            </div>
                            <div class="mt-auto flex items-center gap-4 text-sm">
                                <a href="{{ route('video-bucket.edit', $video) }}" class="text-indigo-600 hover:text-indigo-900 font-medium hover:underline">Edit</a>
                                <a href="{{ $video->video_url }}" target="_blank" class="text-gray-600 hover:text-gray-900 font-medium hover:underline">Play</a>
                                <form action="{{ route('video-bucket.destroy', $video) }}" method="POST" class="ml-auto" onsubmit="return confirm('Delete this video from the bucket? This cannot be undone.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:text-red-900 font-medium hover:underline disabled:text-gray-400 disabled:no-underline" @disabled($video->pages_count > 0) title="{{ $video->pages_count > 0 ? 'Remove it from every page before deleting' : '' }}">Delete</button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

@include('dashboard.video-bucket.partials.add-video-script')
@endsection
