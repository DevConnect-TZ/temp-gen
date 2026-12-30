@extends('layouts.app')

@section('title', 'Edit Bucket Video')
@section('page_title', 'Video Bucket')

@section('content')
<div class="space-y-8 max-w-4xl">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Edit Bucket Video</h1>
        <p class="mt-1 text-sm text-gray-600">Changes show up on every page that uses this video.</p>
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-lg">
            <ul class="text-red-700 text-sm space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('video-bucket.update', $video) }}" enctype="multipart/form-data" class="js-upload-progress-form bg-white rounded-xl shadow-sm p-6 border border-gray-200 space-y-6">
        @csrf
        @method('PUT')

        <div>
            <label for="name" class="block text-sm font-medium text-gray-900 mb-2">Video Name</label>
            <input
                type="text"
                id="name"
                name="name"
                value="{{ old('name', $video->name) }}"
                maxlength="120"
                class="w-full px-4 py-3 border {{ $errors->has('name') ? 'border-red-500' : 'border-gray-300' }} rounded-lg text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                required
            >
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
                <p class="block text-sm font-medium text-gray-900 mb-2">Current Video</p>
                <video src="{{ $video->video_url }}" poster="{{ $video->thumbnail_url }}" controls preload="none" class="w-full aspect-video rounded-lg bg-black"></video>
                <label for="video" class="block text-sm font-medium text-gray-900 mt-4 mb-2">Replace Video <span class="text-gray-500 font-normal">(optional)</span></label>
                <input
                    type="file"
                    id="video"
                    name="video"
                    accept="video/mp4,video/webm,video/ogg"
                    class="block w-full text-sm text-gray-700 file:mr-4 file:py-3 file:px-4 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-medium hover:file:bg-indigo-100"
                >
            </div>

            <div>
                <p class="block text-sm font-medium text-gray-900 mb-2">Current Thumbnail</p>
                <img src="{{ $video->thumbnail_url }}" alt="{{ $video->name }}" class="w-full aspect-video object-cover rounded-lg bg-gray-900">
                <label for="thumbnail" class="block text-sm font-medium text-gray-900 mt-4 mb-2">Replace Thumbnail <span class="text-gray-500 font-normal">(optional)</span></label>
                <input
                    type="file"
                    id="thumbnail"
                    name="thumbnail"
                    accept="image/jpeg,image/png,image/webp"
                    class="block w-full text-sm text-gray-700 file:mr-4 file:py-3 file:px-4 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-medium hover:file:bg-indigo-100"
                >
            </div>
        </div>

        <div class="rounded-lg border border-gray-200 p-4">
            <p class="text-sm font-medium text-gray-900">Used by {{ $video->pages->count() }} {{ Str::plural('page', $video->pages->count()) }}</p>
            @if ($video->pages->isNotEmpty())
                <ul class="mt-2 text-sm text-gray-600 space-y-1">
                    @foreach ($video->pages as $page)
                        <li><a href="{{ route('pages.edit', $page) }}" class="text-indigo-600 hover:underline">{{ $page->title }}</a> <span class="text-gray-400">/{{ $page->slug }}</span></li>
                    @endforeach
                </ul>
            @endif
        </div>

        @include('dashboard.video-bucket.partials.upload-progress')

        <div class="flex gap-4">
            <a href="{{ route('video-bucket.index') }}" class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-3 px-6 rounded-lg transition text-center">Cancel</a>
            <button type="submit" class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-3 px-6 rounded-lg transition">Save Changes</button>
        </div>
    </form>
</div>

@include('dashboard.video-bucket.partials.upload-progress-script')
@endsection
