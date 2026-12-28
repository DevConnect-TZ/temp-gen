@extends('layouts.app')

@section('title', 'Edit Page')
@section('page_title', 'Edit: ' . $page->title)

@section('content')
<form method="POST" action="{{ route('pages.update', $page) }}" class="space-y-8 max-w-4xl">
    @csrf
    @method('PUT')

    <!-- Page Title Section -->
    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
        <h2 class="text-lg font-bold text-gray-900 mb-6">Page Information</h2>

        <!-- Page Title -->
        <div class="mb-6">
            <label for="title" class="block text-sm font-medium text-gray-900 mb-2">Page Title</label>
            <input
                type="text"
                id="title"
                name="title"
                placeholder="Enter page title"
                value="{{ old('title', $page->title) }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
            >
            <p class="text-xs text-gray-600 mt-1">This title will appear in the page header</p>
        </div>

        <!-- Page Slug (Display Only) -->
        <div class="mb-6">
            <label for="slug" class="block text-sm font-medium text-gray-900 mb-2">Page Slug</label>
            <div class="flex gap-2">
                <input
                    type="text"
                    id="slug"
                    readonly
                    value="{{ $page->slug }}"
                    class="flex-1 px-4 py-3 border border-gray-300 rounded-lg text-gray-600 bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                >
            </div>
            <p class="text-xs text-gray-600 mt-1">URL: <strong>/{{ $page->slug }}</strong></p>
        </div>
    </div>

    <!-- Template Information Section -->
    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
        <h2 class="text-lg font-bold text-gray-900 mb-6">Template Information</h2>

        <!-- Template Preview -->
        <div class="mb-6 border border-gray-200 rounded-lg overflow-hidden">
            <div class="h-40 bg-gray-900 flex items-center justify-center">
                @if($page->template === 'template1')
                    <img src="/images/youtubex.jpeg" alt="YouTubeX Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
                    <svg class="w-12 h-12 text-gray-600 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                @elseif($page->template === 'template2')
                    <img src="/images/utamuplus.png" alt="UTAMU+ Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
                    <svg class="w-12 h-12 text-gray-400 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16a1 1 0 001 1h8a1 1 0 001-1V4m0 0H4m12 0h4"/>
                    </svg>
            @elseif($page->template === 'template3')
                <img src="/images/template3.png" alt="MAUTAMU Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @elseif($page->template === 'template4')
                <img src="/images/template4.png" alt="WhatsApp Group Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @elseif($page->template === 'template5')
                <img src="/images/tiktoklive.png" alt="TikTok Live Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @elseif($page->template === 'template6')
                <img src="/images/reel.png" alt="Reel Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @elseif($page->template === 'template7')
                <img src="/images/bongoconnection.svg" alt="BongoConnection Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @elseif($page->template === 'template8')
                <img src="/images/videozetu.svg" alt="Video Zetu Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @elseif($page->template === 'template9')
                <img src="/images/kutombanaxxx.svg" alt="Kutombana XXX Template" class="w-full h-full object-cover" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex'">
            @else
                <div class="text-center">
                        <svg class="w-12 h-12 text-indigo-400 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                        <p class="text-xs text-indigo-600 font-medium">Custom Template</p>
                    </div>
                @endif
            </div>
        </div>

        <!-- Template Details -->
        <div class="p-4 bg-gray-50 rounded-lg border border-gray-200">
            <p class="text-sm text-gray-600">Template Type</p>
            <p class="text-lg font-medium text-gray-900 mt-1">
                @if($page->template === 'template1')
                    YouTubeX Template
                @elseif($page->template === 'template2')
                    UTAMU+ Template
                @elseif($page->template === 'template3')
                    MAUTAMU Template
                @elseif($page->template === 'template4')
                    WhatsApp Group Template
                @elseif($page->template === 'template5')
                    TikTok Live Template
                @elseif($page->template === 'template6')
                    Reel Template
                @elseif($page->template === 'template7')
                    BongoConnection
                @elseif($page->template === 'template8')
                    Video Zetu
                @elseif($page->template === 'template9')
                    Kutombana XXX
                @else
                    Custom Template
                @endif
            </p>
            <p class="text-xs text-gray-600 mt-2">
                @if(in_array($page->template, ['custom', 'template5', 'template6', 'template7', 'template8', 'template9'], true))
                    Template with uploaded video
                @else
                    Pre-built template (cannot be changed)
                @endif
            </p>
        </div>
    </div>

    <!-- Video Upload Section (only for custom/tiktok template) -->
    @if(in_array($page->template, ['custom', 'template5', 'template6', 'template7', 'template8', 'template9'], true))
    <div id="videoSection" class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
        <h2 class="text-lg font-bold text-gray-900 mb-6">Background Video</h2>

        @if($page->video_path)
        <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
            <p class="text-sm font-medium text-green-800">✓ Video currently uploaded</p>
            <p class="text-xs text-green-700 mt-1">Upload a new video to replace the current one</p>
        </div>
        @endif

        <input type="hidden" id="videoPathInput" name="video_path" value="{{ $page->video_path }}">
        <input type="hidden" id="videoPathsContainer" name="video_paths" value="{{ json_encode($page->videos ?? null) }}">
        <input type="hidden" id="thumbnailsContainer" name="thumbnails" value="{{ json_encode($page->thumbnails ?? []) }}">
        <input type="hidden" id="videoTitlesContainer" name="video_titles" value="{{ json_encode($page->video_titles ?? []) }}">

        <!-- Drag & Drop Area -->
        <div
            id="dragDropZone"
            class="border-2 border-dashed border-gray-300 rounded-lg p-12 text-center hover:border-indigo-500 hover:bg-indigo-50 transition cursor-pointer {{ in_array($page->template, ['template7', 'template8', 'template9'], true) ? 'hidden' : '' }}"
        >
            <input type="file" id="videoFile" name="video" accept="video/*" multiple class="hidden">

            <svg class="w-12 h-12 text-gray-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>

            <p class="text-base font-medium text-gray-900 mb-1">Drag and drop your video(s) here</p>
            <p class="text-sm text-gray-600 mb-4">or click to browse</p>
            <p class="text-xs text-gray-500">MP4, WebM, OGG (Max 500MB each). You can upload multiple videos. Then upload a thumbnail image for each video.</p>

            <div id="videoDetails" class="mt-4 hidden text-left bg-gray-50 border border-gray-200 rounded-lg p-4">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p id="videoFileName" class="text-sm font-medium text-gray-900 truncate"></p>
                        <p id="videoFileSize" class="text-xs text-gray-600 mt-0.5"></p>
                    </div>
                    <button type="button" id="videoRemoveBtn" class="text-xs font-medium text-red-600 hover:text-red-800 flex-shrink-0">Remove</button>
                </div>
                <div id="videoMetaInfo" class="mt-2 hidden text-xs text-gray-600"></div>
                <div id="videoInspectStatus" class="mt-2 hidden text-xs font-medium"></div>
            </div>

            <button type="button" id="addAnotherVideoBtn" class="mt-4 hidden inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-sm font-medium rounded-lg transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Add another video
            </button>

            <!-- Upload Progress -->
            <div id="uploadProgress" class="mt-6 hidden">
                <div class="flex items-center justify-between mb-2">
                    <p class="text-sm font-medium text-gray-900">
                        <span id="uploadStage">Checking video...</span>
                    </p>
                    <p class="text-sm font-bold text-indigo-600" id="uploadPercent">0%</p>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-3 overflow-hidden">
                    <div id="uploadProgressBar" class="bg-indigo-600 h-3 rounded-full transition-all duration-300" style="width: 0%"></div>
                </div>
                <div class="flex items-center justify-between mt-2">
                    <p class="text-xs text-gray-600" id="uploadStats">Preparing upload...</p>
                    <button type="button" id="uploadCancelBtn" class="text-xs font-medium text-red-600 hover:text-red-800">Cancel</button>
                </div>
                <p class="text-xs text-gray-500 mt-2">Keep this page open while the video uploads</p>
            </div>
        </div>

        <div id="videoList" class="mt-4 hidden space-y-3 {{ in_array($page->template, ['template7', 'template8', 'template9'], true) ? 'hidden' : '' }}"></div>

        @if(in_array($page->template, ['template7', 'template8', 'template9'], true))
        <div id="bongoSlotsSection" class="mt-4">
            <div class="mb-4">
                <label for="bongoVideoCount" class="block text-sm font-medium text-gray-900 mb-2">Number of videos</label>
                <input
                    type="number"
                    id="bongoVideoCount"
                    min="1"
                    max="50"
                    value="{{ max(1, count($page->videos ?? [])) }}"
                    class="w-full max-w-xs px-4 py-2.5 border border-gray-300 rounded-lg text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                >
                <p class="text-xs text-gray-600 mt-1">Select how many videos you need to upload. Each slot requires a video and its thumbnail image.</p>
            </div>
            <div id="bongoSlotsList" class="space-y-4"></div>
            <p id="bongoSlotsError" class="hidden mt-3 text-xs font-medium text-red-600"></p>
        </div>
        @endif
    </div>
    @endif

    <!-- Account Name Section (only for TikTok Live template) -->
    @if($page->template === 'template5')
    <div id="accountNameSection" class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
        <h2 class="text-lg font-bold text-gray-900 mb-6">Live Account Name</h2>

        <label for="account_name" class="block text-sm font-medium text-gray-900 mb-2">Account Name</label>
        <input
            type="text"
            id="account_name"
            name="account_name"
            placeholder="e.g. @juma_live"
            value="{{ old('account_name', $page->account_name) }}"
            class="w-full px-4 py-3 border border-gray-300 rounded-lg text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
        >
        <p class="text-xs text-gray-600 mt-1">Shown at the top-right of the TikTok LIVE screen</p>
    </div>
    @endif

    <!-- Payment Settings Section -->
    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
        <h2 class="text-lg font-bold text-gray-900 mb-6">Payment Settings</h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <!-- Price Input -->
            <div>
                <label for="price" class="block text-sm font-medium text-gray-900 mb-2">Price (TZS)</label>
                <div class="relative">
                    <span class="absolute left-4 top-3 text-gray-600">TZS</span>
                    <input
                        type="number"
                        id="price"
                        name="price"
                        placeholder="0.00"
                        step="0.01"
                        min="0"
                        value="{{ old('price', $page->price ?? '') }}"
                        class="w-full pl-12 pr-4 py-3 border border-gray-300 rounded-lg text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                    >
                </div>
                <p class="text-xs text-gray-600 mt-1">Set the price in Tanzanian Shilling (TZS) for accessing this page</p>
            </div>

            <!-- Payment Gateway Selection -->
            <div>
                <label class="block text-sm font-medium text-gray-900 mb-2">Payment Gateway</label>
                <select
                    name="payment_gateway"
                    id="payment_gateway"
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                >
                    <option value="">None</option>
                    <option value="sonicpesa" {{ old('payment_gateway', $page->payment_gateway) === 'sonicpesa' ? 'selected' : '' }}>SonicPesa</option>
                    <option value="snippe" {{ old('payment_gateway', $page->payment_gateway) === 'snippe' ? 'selected' : '' }}>Snippe</option>
                    <option value="fastlipa" {{ old('payment_gateway', $page->payment_gateway) === 'fastlipa' ? 'selected' : '' }}>FastLipa</option>
                    <option value="mobilipa" {{ old('payment_gateway', $page->payment_gateway) === 'mobilipa' ? 'selected' : '' }}>Mobilipa</option>
                    <option value="pesalink" {{ old('payment_gateway', $page->payment_gateway) === 'pesalink' ? 'selected' : '' }}>PesaLink</option>
                </select>

                <!-- PesaLink Account Selection (shown only when PesaLink is selected) -->
                <div id="pesalinkAccountWrapper" class="mt-4 {{ $page->payment_gateway === 'pesalink' ? '' : 'hidden' }}">
                    <label for="pesalink_account_id" class="block text-sm font-medium text-gray-900 mb-2">PesaLink Sub-Account</label>
                    <select name="pesalink_account_id" id="pesalink_account_id" class="w-full px-4 py-3 border border-gray-300 rounded-lg text-gray-900 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent transition">
                        <option value="">Select a PesaLink account...</option>
                        @foreach(\App\Models\PesaLinkAccount::where('is_active', true)->get() as $account)
                            <option value="{{ $account->id }}" {{ old('pesalink_account_id', $page->pesalink_account_id) == $account->id ? 'selected' : '' }}>{{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Payment Delay -->
            <div>
                <label for="delay" class="block text-sm font-medium text-gray-900 mb-2">Payment Delay (seconds)</label>
                <input
                    type="number"
                    id="delay"
                    name="payment_delay"
                    placeholder="0"
                    min="0"
                    value="{{ old('payment_delay', $page->payment_delay ?? '') }}"
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                >
                <p class="text-xs text-gray-600 mt-1">Seconds a video plays before the payment popup appears. Leave empty to use the template default (3s for templates 7, 8 and 9).</p>
            </div>
        </div>
    </div>

    <!-- Status Section -->
    <div class="bg-white rounded-xl shadow-sm p-6 border border-gray-200">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-bold text-gray-900">Page Status</h2>
                <p class="text-sm text-gray-600 mt-1">Activate or deactivate this page</p>
            </div>

            <!-- Toggle Switch -->
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="checkbox" id="active" name="is_active" class="sr-only peer" {{ $page->is_active ? 'checked' : '' }}>
                <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
            </label>
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="flex gap-4 pt-6">
        <button
            type="submit"
            class="flex-1 bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-3 px-6 rounded-lg transition duration-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
        >
            Save Changes
        </button>
        <a
            href="{{ route('pages.index') }}"
            class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-3 px-6 rounded-lg transition duration-200 text-center"
        >
            Cancel
        </a>
    </div>
</form>

<script>
    const dragDropZone = document.getElementById('dragDropZone');
    const videoFile = document.getElementById('videoFile');

    @if(in_array($page->template, ['custom', 'template5', 'template6', 'template7', 'template8', 'template9'], true))
    const videoDetails = document.getElementById('videoDetails');
    const videoFileName = document.getElementById('videoFileName');
    const videoFileSize = document.getElementById('videoFileSize');
    const videoMetaInfo = document.getElementById('videoMetaInfo');
    const videoInspectStatus = document.getElementById('videoInspectStatus');
    const videoRemoveBtn = document.getElementById('videoRemoveBtn');
    const addAnotherVideoBtn = document.getElementById('addAnotherVideoBtn');
    const videoPathInput = document.getElementById('videoPathInput');
    const videoPathsContainer = document.getElementById('videoPathsContainer');
    const thumbnailsContainer = document.getElementById('thumbnailsContainer');
    const videoTitlesContainer = document.getElementById('videoTitlesContainer');
    const videoList = document.getElementById('videoList');
    const uploadProgress = document.getElementById('uploadProgress');
    const uploadStage = document.getElementById('uploadStage');
    const uploadPercent = document.getElementById('uploadPercent');
    const uploadProgressBar = document.getElementById('uploadProgressBar');
    const uploadStats = document.getElementById('uploadStats');
    const uploadCancelBtn = document.getElementById('uploadCancelBtn');
    const pageForm = document.querySelector('form[action*="/pages/"]');
    const uploadVideoUrl = @json(route('pages.upload-video'));
    const uploadThumbnailUrl = @json(route('pages.upload-thumbnail'));
    const pageVideoPath = @json($page->video_path ?? '');
    const initialVideoPaths = @json($page->videos ?? []);
    const initialThumbnails = @json($page->thumbnails ?? []);
    const initialVideoTitles = @json($page->video_titles ?? []);
    const isBongoTemplate = {{ in_array($page->template, ['template7', 'template8', 'template9'], true) ? 'true' : 'false' }};
    const bongoSlotsSection = document.getElementById('bongoSlotsSection');
    const bongoVideoCount = document.getElementById('bongoVideoCount');
    const bongoSlotsList = document.getElementById('bongoSlotsList');
    const bongoSlotsError = document.getElementById('bongoSlotsError');

    const MAX_VIDEO_SIZE = 500 * 1024 * 1024;
    const ALLOWED_EXTENSIONS = ['mp4', 'webm', 'ogv'];
    let activeUpload = null;
    let uploadInProgress = false;
    let uploadedVideoPaths = [];
    let uploadedThumbnails = [];
    let thumbnailUploadsInProgress = 0;
    let bongoSlots = [];
    let bongoShowMissing = false;
    let bongoSlotsInitialized = false;
    let bongoUploadsInProgress = 0;

    // Video drag & drop
    dragDropZone.addEventListener('click', () => videoFile.click());

    dragDropZone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dragDropZone.classList.add('border-indigo-500', 'bg-indigo-50');
    });

    dragDropZone.addEventListener('dragleave', () => {
        dragDropZone.classList.remove('border-indigo-500', 'bg-indigo-50');
    });

    dragDropZone.addEventListener('drop', (e) => {
        e.preventDefault();
        dragDropZone.classList.remove('border-indigo-500', 'bg-indigo-50');
        if (e.dataTransfer.files.length > 0) {
            videoFile.files = e.dataTransfer.files;
            handleVideoSelected();
        }
    });

    videoFile.addEventListener('change', handleVideoSelected);

    videoRemoveBtn.addEventListener('click', () => {
        if (activeUpload) {
            activeUpload.abort();
        }
        activeUpload = null;
        videoFile.value = '';
        uploadedVideoPaths = Array.isArray(initialVideoPaths) ? initialVideoPaths.slice() : [];
        uploadedThumbnails = Array.isArray(initialThumbnails) ? initialThumbnails.slice() : [];
        while (uploadedThumbnails.length < uploadedVideoPaths.length) {
            uploadedThumbnails.push(null);
        }
        uploadedThumbnails = uploadedThumbnails.slice(0, uploadedVideoPaths.length);
        syncVideoFields();
        renderVideoList();
        addAnotherVideoBtn.classList.add('hidden');
        hideUploadUI();
        resetVideoUI();
    });

    addAnotherVideoBtn.addEventListener('click', () => {
        videoFile.value = '';
        videoFile.click();
    });

    function resetVideoUI() {
        videoDetails.classList.add('hidden');
        videoMetaInfo.classList.add('hidden');
        videoInspectStatus.classList.add('hidden');
        videoInspectStatus.className = 'mt-2 hidden text-xs font-medium';
        uploadInProgress = false;
    }

    function formatBytes(bytes) {
        if (bytes >= 1024 * 1024 * 1024) {
            return (bytes / (1024 * 1024 * 1024)).toFixed(2) + ' GB';
        }
        if (bytes >= 1024 * 1024) {
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }
        return (bytes / 1024).toFixed(0) + ' KB';
    }

    function formatDuration(seconds) {
        if (!isFinite(seconds)) {
            return 'unknown';
        }
        const mins = Math.floor(seconds / 60);
        const secs = Math.round(seconds % 60);
        return mins + ':' + String(secs).padStart(2, '0');
    }

    function setInspectStatus(text, type) {
        videoInspectStatus.classList.remove('hidden');
        if (type === 'error') {
            videoInspectStatus.className = 'mt-2 text-xs font-medium text-red-600';
        } else if (type === 'ok') {
            videoInspectStatus.className = 'mt-2 text-xs font-medium text-green-600';
        } else {
            videoInspectStatus.className = 'mt-2 text-xs font-medium text-gray-600';
        }
        videoInspectStatus.textContent = text;
    }

    /**
     * Verify the browser can actually decode and play the selected file by
     * loading its metadata, so we know it will play before uploading.
     */
    function verifyVideoIsPlayable(file) {
        return new Promise((resolve) => {
            const objectUrl = URL.createObjectURL(file);
            const probe = document.createElement('video');
            probe.preload = 'metadata';
            probe.muted = true;

            const cleanup = () => URL.revokeObjectURL(objectUrl);
            const timeout = setTimeout(() => {
                cleanup();
                resolve({ ok: false, error: 'Could not read the video file. It may be corrupted.' });
            }, 20000);

            probe.addEventListener('loadedmetadata', () => {
                clearTimeout(timeout);
                const meta = {
                    ok: probe.videoWidth > 0 && probe.duration > 0,
                    duration: probe.duration,
                    width: probe.videoWidth,
                    height: probe.videoHeight,
                };
                cleanup();
                resolve(meta.ok ? meta : { ...meta, error: 'The video has no playable track.' });
            });

            probe.addEventListener('error', () => {
                clearTimeout(timeout);
                cleanup();
                resolve({ ok: false, error: 'This file cannot be played by the browser. Please upload a valid MP4, WebM or OGV video.' });
            });

            probe.src = objectUrl;
        });
    }

    async function handleVideoSelected() {
        if (videoFile.files.length === 0) {
            return;
        }

        // Keep any videos already assigned to this page so "add another"
        // appends to the existing set instead of replacing it.
        const existing = [];
        try {
            const parsed = JSON.parse(videoPathsContainer.value || 'null');
            if (Array.isArray(parsed)) {
                parsed.forEach((p) => { if (typeof p === 'string' && p) { existing.push(p); } });
            }
        } catch (e) {
            /* ignore malformed stored paths */
        }
        uploadedVideoPaths = existing;
        let existingThumbs = [];
        try {
            const parsedThumbs = JSON.parse(thumbnailsContainer.value || '[]');
            if (Array.isArray(parsedThumbs)) {
                existingThumbs = parsedThumbs.slice();
            }
        } catch (e) {
            /* ignore malformed stored thumbnails */
        }
        while (existingThumbs.length < uploadedVideoPaths.length) {
            existingThumbs.push(null);
        }
        uploadedThumbnails = existingThumbs.slice(0, uploadedVideoPaths.length);
        videoPathInput.value = uploadedVideoPaths[0] || pageVideoPath;
        renderVideoList();

        hideUploadUI();
        resetVideoUI();

        const files = Array.from(videoFile.files);
        videoDetails.classList.remove('hidden');
        videoFileName.textContent = files.length + ' video' + (files.length > 1 ? 's' : '') + ' selected';
        videoFileSize.textContent = formatBytes(files.reduce((sum, f) => sum + f.size, 0));
        setInspectStatus('Verifying and uploading ' + files.length + ' video' + (files.length > 1 ? 's' : '') + '...', 'checking');

        const totalAfter = uploadedVideoPaths.length + files.length;

        for (const file of files) {
            const ok = await verifyAndUpload(file);
            if (!ok) {
                return;
            }
        }

        if (uploadedVideoPaths.length === totalAfter) {
            syncVideoFields();
            renderVideoList();
            videoMetaInfo.classList.remove('hidden');
            videoMetaInfo.textContent = uploadedVideoPaths.length + ' video' + (uploadedVideoPaths.length > 1 ? 's' : '') + ' uploaded • ready to play';
            setInspectStatus('✓ All videos uploaded successfully', 'ok');
            addAnotherVideoBtn.classList.remove('hidden');
            addAnotherVideoBtn.textContent = '+ Add another video (' + uploadedVideoPaths.length + ' total)';
        }
    }

    async function verifyAndUpload(file) {
        const extension = file.name.split('.').pop().toLowerCase();

        if (!ALLOWED_EXTENSIONS.includes(extension)) {
            setInspectStatus('✗ Unsupported format ".' + extension + '". Allowed: MP4, WebM, OGV.', 'error');
            return false;
        }

        if (file.size === 0) {
            setInspectStatus('✗ The selected file is empty.', 'error');
            return false;
        }

        if (file.size > MAX_VIDEO_SIZE) {
            setInspectStatus('✗ File is ' + formatBytes(file.size) + '. Maximum allowed size is 500 MB.', 'error');
            return false;
        }

        const probe = await verifyVideoIsPlayable(file);

        if (!probe.ok) {
            setInspectStatus('✗ ' + probe.error, 'error');
            return false;
        }

        setInspectStatus('✓ ' + file.name + ' verified (' + formatDuration(probe.duration) + ') - uploading...', 'ok');

        return startVideoUpload(file);
    }

    /**
     * Upload one selected video immediately so the upload progress is shown
     * right after the file is chosen. On success the returned path is added
     * to the hidden videos field referenced by the page form.
     */
    function startVideoUpload(file) {
        return new Promise((resolve) => {
            const csrfToken = pageForm.querySelector('input[name="_token"]').value;
            const formData = new FormData();
            formData.append('video', file);

            uploadInProgress = true;
            resetUploadBar();
            showUploadUI();

            const xhr = new XMLHttpRequest();
            activeUpload = xhr;
            const startTime = Date.now();

            xhr.open('POST', uploadVideoUrl);
            xhr.responseType = 'json';
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);

            xhr.upload.addEventListener('progress', (event) => updateUploadProgress(event, startTime));
            xhr.addEventListener('load', () => {
                uploadInProgress = false;
                activeUpload = null;

                if (xhr.status === 200 && xhr.response?.status === 'success') {
                    const path = xhr.response.data.video_path;
                    uploadedVideoPaths.push(path);
                    uploadedThumbnails.push(null);
                    syncVideoFields();
                    renderVideoList();
                    uploadStage.textContent = 'Upload complete';
                    uploadPercent.textContent = '100%';
                    uploadProgressBar.style.width = '100%';
                    uploadStats.textContent = formatBytes(file.size) + ' uploaded';
                    setInspectStatus('✓ ' + file.name + ' uploaded successfully', 'ok');
                    resolve(true);
                } else if (xhr.status === 422) {
                    const message = Object.values(xhr.response?.errors || {}).flat().join(' ')
                        || (xhr.response?.message || 'The video was rejected. Please try another file.');
                    showUploadError(message);
                    setInspectStatus('✗ Upload failed - select another video or try again', 'error');
                    resolve(false);
                } else {
                    showUploadError(xhr.response?.message || 'Upload failed (HTTP ' + xhr.status + '). Please try again.');
                    setInspectStatus('✗ Upload failed - select another video or try again', 'error');
                    resolve(false);
                }
            });
            xhr.addEventListener('error', () => {
                uploadInProgress = false;
                activeUpload = null;
                showUploadError('Network error during upload. Please check your connection and try again.');
                setInspectStatus('✗ Upload failed - select another video or try again', 'error');
                resolve(false);
            });
            xhr.addEventListener('abort', () => {
                uploadInProgress = false;
                activeUpload = null;
                showUploadError('Upload cancelled.');
                setInspectStatus('✗ Upload cancelled - select the video again to retry', 'error');
                resolve(false);
            });

            xhr.send(formData);
        });
    }

    function showUploadUI() {
        uploadProgress.classList.remove('hidden');
        uploadStage.textContent = 'Uploading video...';
        uploadPercent.textContent = '0%';
        uploadProgressBar.style.width = '0%';
        uploadStats.textContent = 'Preparing upload...';
    }

    function hideUploadUI() {
        uploadProgress.classList.add('hidden');
    }

    function updateUploadProgress(event, startTime) {
        if (!event.lengthComputable) {
            return;
        }

        const percent = Math.round((event.loaded / event.total) * 100);
        const uploaded = formatBytes(event.loaded);
        const total = formatBytes(event.total);
        const elapsedSeconds = Math.max((Date.now() - startTime) / 1000, 0.5);
        const speed = event.loaded / elapsedSeconds;
        const remainingBytes = Math.max(event.total - event.loaded, 0);
        const etaSeconds = speed > 0 ? remainingBytes / speed : 0;
        const etaMinutes = Math.floor(etaSeconds / 60);
        const eta = etaMinutes + ':' + String(Math.round(etaSeconds % 60)).padStart(2, '0');

        uploadPercent.textContent = percent + '%';
        uploadProgressBar.style.width = percent + '%';
        uploadStats.textContent = uploaded + ' of ' + total + ' • ' + formatBytes(speed) + '/s • ETA ' + eta;
    }

    function showUploadError(message) {
        uploadStage.textContent = 'Upload failed';
        uploadPercent.textContent = '';
        uploadProgressBar.classList.remove('bg-indigo-600');
        uploadProgressBar.classList.add('bg-red-600');
        uploadStats.textContent = message;
    }

    function resetUploadBar() {
        uploadProgressBar.classList.remove('bg-red-600');
        uploadProgressBar.classList.add('bg-indigo-600');
    }

    uploadCancelBtn.addEventListener('click', () => {
        if (activeUpload) {
            activeUpload.abort();
        }
    });

    function setBongoError(message) {
        if (!bongoSlotsError) {
            return;
        }
        if (message) {
            bongoSlotsError.textContent = message;
            bongoSlotsError.classList.remove('hidden');
        } else {
            bongoSlotsError.textContent = '';
            bongoSlotsError.classList.add('hidden');
        }
    }

    function resizeBongoSlots(count) {
        bongoSlots = bongoSlots.slice(0, count);
        while (bongoSlots.length < count) {
            bongoSlots.push({
                title: '',
                videoPath: null,
                thumbnailPath: null,
                videoUploading: false,
                thumbnailUploading: false,
                videoError: '',
                thumbnailError: '',
            });
        }
        syncBongoFields();
        renderBongoSlots();
    }

    function initBongoSlotsFromExisting(existingVideos, existingThumbnails, existingTitles = []) {
        const videos = Array.isArray(existingVideos) ? existingVideos : [];
        const thumbnails = Array.isArray(existingThumbnails) ? existingThumbnails : [];
        const titles = Array.isArray(existingTitles) ? existingTitles : [];
        const count = Math.max(videos.length, 1);
        bongoVideoCount.value = count;
        bongoSlots = [];
        for (let i = 0; i < count; i++) {
            bongoSlots.push({
                title: typeof titles[i] === 'string' ? titles[i] : '',
                videoPath: videos[i] || null,
                thumbnailPath: thumbnails[i] || null,
                videoUploading: false,
                thumbnailUploading: false,
                videoError: '',
                thumbnailError: '',
            });
        }
        bongoSlotsInitialized = true;
        syncBongoFields();
        renderBongoSlots();
    }

    function syncBongoFields() {
        const firstVideo = bongoSlots.find((slot) => slot.videoPath)?.videoPath || '';
        videoPathInput.value = firstVideo;
        videoPathsContainer.value = JSON.stringify(bongoSlots.map((slot) => slot.videoPath));
        thumbnailsContainer.value = JSON.stringify(bongoSlots.map((slot) => slot.thumbnailPath));
        if (videoTitlesContainer) {
            videoTitlesContainer.value = JSON.stringify(bongoSlots.map((slot) => (slot.title || '').trim()));
        }
    }

    function createBongoFilePicker(input, options) {
        const picker = document.createElement('label');
        picker.style.position = 'relative';
        picker.className = 'flex items-center gap-3 w-full p-3 bg-white border-2 border-dashed rounded-lg cursor-pointer transition '
            + (options.disabled ? 'border-gray-200' : options.hasFile ? '' : 'border-gray-300 hover:border-indigo-500 hover:bg-indigo-50');
        if (options.disabled) {
            picker.style.opacity = '0.6';
            picker.style.pointerEvents = 'none';
        }
        if (options.hasFile) {
            picker.style.borderColor = '#6ee7b7';
            picker.style.backgroundColor = '#ecfdf5';
        }
        input.style.cssText = 'position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;';
        input.tabIndex = -1;

        const icon = document.createElement('span');
        icon.className = 'flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg ' + (options.hasFile ? '' : 'bg-indigo-50 text-indigo-600');
        if (options.hasFile) {
            icon.style.backgroundColor = '#d1fae5';
            icon.style.color = '#047857';
        }
        icon.innerHTML = options.icon;

        const copy = document.createElement('span');
        copy.className = 'min-w-0 flex-1';

        const title = document.createElement('span');
        title.className = 'block text-sm font-semibold text-gray-800';
        title.textContent = options.hasFile ? options.changeLabel : options.chooseLabel;

        const hint = document.createElement('span');
        hint.className = 'block text-xs text-gray-500 mt-0.5';
        hint.textContent = options.hint;
        copy.append(title, hint);

        const action = document.createElement('span');
        action.className = 'flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full text-white bg-indigo-600';
        if (options.hasFile) {
            action.style.backgroundColor = '#059669';
        }
        action.innerHTML = options.hasFile
            ? '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>'
            : '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 16V4m0 0L7 9m5-5l5 5M4 20h16"/></svg>';

        picker.append(input, icon, copy, action);
        return picker;
    }

    function renderBongoSlots() {
        if (!bongoSlotsList) {
            return;
        }

        const focusedTitle = document.activeElement && document.activeElement.dataset
            ? document.activeElement.dataset.slotTitle
            : undefined;
        const focusedSelection = focusedTitle !== undefined
            ? [document.activeElement.selectionStart, document.activeElement.selectionEnd]
            : null;

        bongoSlotsList.innerHTML = '';

        bongoSlots.forEach((slot, index) => {
            const card = document.createElement('div');
            const highlightSlot = bongoShowMissing && isBongoSlotIncomplete(slot);
            card.className = 'p-4 rounded-lg border ' + (highlightSlot ? 'bg-red-50 border-red-500' : 'bg-gray-50 border-gray-200');

            const title = document.createElement('p');
            title.className = 'text-sm font-semibold text-gray-900 mb-3';
            title.textContent = 'Video ' + (index + 1);
            card.appendChild(title);

            const titleGroup = document.createElement('div');
            titleGroup.className = 'mb-4';
            const titleLabel = document.createElement('label');
            titleLabel.className = 'block text-xs font-semibold uppercase tracking-wide text-gray-600 mb-1';
            titleLabel.textContent = 'Video title (optional)';
            const titleInput = document.createElement('input');
            titleInput.type = 'text';
            titleInput.maxLength = 120;
            titleInput.value = slot.title || '';
            titleInput.placeholder = 'e.g. Video ' + (index + 1);
            titleInput.dataset.slotTitle = String(index);
            titleInput.id = 'bongoSlotTitle' + index;
            titleLabel.htmlFor = titleInput.id;
            titleInput.className = 'w-full px-3 py-2.5 bg-white border border-gray-300 rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition';
            titleInput.addEventListener('input', () => {
                slot.title = titleInput.value;
                syncBongoFields();
            });
            titleGroup.append(titleLabel, titleInput);
            card.appendChild(titleGroup);

            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-1 md:grid-cols-2 gap-4';

            const videoGroup = document.createElement('div');
            const videoLabel = document.createElement('p');
            videoLabel.className = 'block text-xs font-semibold uppercase tracking-wide text-gray-600 mb-1';
            videoLabel.textContent = 'Video file';
            const videoInput = document.createElement('input');
            videoInput.type = 'file';
            videoInput.accept = 'video/mp4,video/webm,video/ogg,.mp4,.webm,.ogv';
            videoInput.disabled = slot.videoUploading;
            videoInput.addEventListener('change', () => {
                if (videoInput.files && videoInput.files[0]) {
                    handleBongoVideoSelected(index, videoInput.files[0]);
                }
            });
            const videoPicker = createBongoFilePicker(videoInput, {
                disabled: slot.videoUploading,
                hasFile: Boolean(slot.videoPath),
                icon: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="3" y="5" width="13" height="14" rx="2" stroke-width="2"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 10l5-3v10l-5-3"/></svg>',
                chooseLabel: 'Choose video file',
                changeLabel: 'Change video',
                hint: 'MP4, WebM or OGV • Max 500MB',
            });
            const videoStatus = document.createElement('p');
            videoStatus.className = 'text-xs mt-1 ' + (slot.videoError ? 'text-red-600' : slot.videoPath ? 'text-green-600' : bongoShowMissing ? 'text-red-600 font-semibold' : 'text-gray-500');
            videoStatus.textContent = slot.videoUploading
                ? 'Uploading video...'
                : slot.videoError || (slot.videoPath ? '✓ Video ready' : 'Video required');
            videoGroup.append(videoLabel, videoPicker, videoStatus);

            const progressWrap = document.createElement('div');
            progressWrap.className = 'mt-2' + (slot.videoUploading ? '' : ' hidden');
            progressWrap.setAttribute('data-bongo-progress', String(index));

            const progressMeta = document.createElement('div');
            progressMeta.className = 'flex items-center justify-between text-[10px] font-semibold text-gray-600';
            const progressLabel = document.createElement('span');
            progressLabel.textContent = 'Uploading video...';
            const progressText = document.createElement('span');
            progressText.setAttribute('data-bongo-progress-text', '');
            progressText.textContent = (slot.videoProgress || 0) + '%';
            progressMeta.append(progressLabel, progressText);

            const progressTrack = document.createElement('div');
            progressTrack.className = 'w-full bg-gray-200 rounded-full h-1.5 mt-1 overflow-hidden';
            const progressBar = document.createElement('div');
            progressBar.className = 'bg-indigo-600 h-1.5 rounded-full transition-all duration-150';
            progressBar.setAttribute('data-bongo-progress-bar', '');
            progressBar.style.width = (slot.videoProgress || 0) + '%';
            progressTrack.appendChild(progressBar);
            progressWrap.append(progressMeta, progressTrack);
            videoGroup.appendChild(progressWrap);

            const thumbnailGroup = document.createElement('div');
            const thumbnailLabel = document.createElement('p');
            thumbnailLabel.className = 'block text-xs font-semibold uppercase tracking-wide text-gray-600 mb-1';
            thumbnailLabel.textContent = 'Thumbnail image';
            const thumbnailInput = document.createElement('input');
            thumbnailInput.type = 'file';
            thumbnailInput.accept = 'image/jpeg,image/png,image/webp';
            thumbnailInput.disabled = slot.thumbnailUploading;
            thumbnailInput.addEventListener('change', () => {
                if (thumbnailInput.files && thumbnailInput.files[0]) {
                    handleBongoThumbnailSelected(index, thumbnailInput.files[0]);
                }
            });
            const thumbnailPicker = createBongoFilePicker(thumbnailInput, {
                disabled: slot.thumbnailUploading,
                hasFile: Boolean(slot.thumbnailPath),
                icon: '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2" stroke-width="2"/><circle cx="8.5" cy="10" r="1.5" fill="currentColor" stroke="none"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 16l-5-5-4 4-2-2-5 5"/></svg>',
                chooseLabel: 'Choose thumbnail image',
                changeLabel: 'Change thumbnail',
                hint: 'JPG, PNG or WebP • Max 5MB',
            });
            const thumbnailStatus = document.createElement('p');
            thumbnailStatus.className = 'text-xs mt-1 ' + (slot.thumbnailError ? 'text-red-600' : slot.thumbnailPath ? 'text-green-600' : bongoShowMissing ? 'text-red-600 font-semibold' : 'text-gray-500');
            thumbnailStatus.textContent = slot.thumbnailUploading
                ? 'Uploading thumbnail...'
                : slot.thumbnailError || (slot.thumbnailPath ? '✓ Thumbnail ready' : 'Thumbnail required');
            thumbnailGroup.append(thumbnailLabel, thumbnailPicker, thumbnailStatus);

            grid.append(videoGroup, thumbnailGroup);
            card.appendChild(grid);
            bongoSlotsList.appendChild(card);
        });

        if (focusedTitle !== undefined) {
            const restoredInput = bongoSlotsList.querySelector('[data-slot-title="' + focusedTitle + '"]');
            if (restoredInput) {
                restoredInput.focus();
                if (focusedSelection) {
                    restoredInput.setSelectionRange(focusedSelection[0], focusedSelection[1]);
                }
            }
        }
    }

    function updateBongoSlotProgress(index) {
        if (!bongoSlotsList) {
            return;
        }
        const slot = bongoSlots[index];
        const wrap = bongoSlotsList.querySelector('[data-bongo-progress="' + index + '"]');
        if (!slot || !wrap) {
            return;
        }
        const percent = Math.max(0, Math.min(100, slot.videoProgress || 0));
        const bar = wrap.querySelector('[data-bongo-progress-bar]');
        const text = wrap.querySelector('[data-bongo-progress-text]');
        if (bar) {
            bar.style.width = percent + '%';
        }
        if (text) {
            text.textContent = percent + '%';
        }
    }

    async function handleBongoVideoSelected(index, file) {
        const slot = bongoSlots[index];
        if (!slot) {
            return;
        }

        slot.videoError = '';
        slot.thumbnailError = '';

        const extension = file.name.split('.').pop().toLowerCase();
        if (!ALLOWED_EXTENSIONS.includes(extension)) {
            slot.videoError = 'Unsupported format. Allowed: MP4, WebM, OGV.';
            renderBongoSlots();
            return;
        }

        if (file.size > MAX_VIDEO_SIZE) {
            slot.videoError = 'Video is too large. Maximum size is 500MB.';
            renderBongoSlots();
            return;
        }

        slot.videoUploading = true;
        slot.videoProgress = 0;
        renderBongoSlots();

        try {
            const playable = await verifyVideoIsPlayable(file);
            if (!playable.ok) {
                slot.videoUploading = false;
                slot.videoProgress = 0;
                slot.videoError = playable.error || 'This video could not be played. Please select another video.';
                renderBongoSlots();
                return;
            }

            const path = await uploadBongoFile(uploadVideoUrl, 'video', file, (percent) => {
                slot.videoProgress = percent;
                updateBongoSlotProgress(index);
            });
            slot.videoUploading = false;
            slot.videoProgress = 0;
            slot.videoPath = path;
            slot.thumbnailPath = null;
            setBongoError('');
            syncBongoFields();
            renderBongoSlots();
        } catch (error) {
            slot.videoUploading = false;
            slot.videoProgress = 0;
            slot.videoError = error?.message || 'Video upload failed.';
            renderBongoSlots();
        }
    }

    async function handleBongoThumbnailSelected(index, file) {
        const slot = bongoSlots[index];
        if (!slot) {
            return;
        }

        slot.thumbnailError = '';

        const extension = file.name.split('.').pop().toLowerCase();
        if (!['jpg', 'jpeg', 'png', 'webp'].includes(extension)) {
            slot.thumbnailError = 'Unsupported image format. Allowed: JPG, PNG, WebP.';
            renderBongoSlots();
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            slot.thumbnailError = 'Thumbnail is too large. Maximum size is 5MB.';
            renderBongoSlots();
            return;
        }

        slot.thumbnailUploading = true;
        renderBongoSlots();

        try {
            const path = await uploadBongoFile(uploadThumbnailUrl, 'thumbnail', file);
            slot.thumbnailUploading = false;
            slot.thumbnailPath = path;
            setBongoError('');
            syncBongoFields();
            renderBongoSlots();
        } catch (error) {
            slot.thumbnailUploading = false;
            slot.thumbnailError = error?.message || 'Thumbnail upload failed.';
            renderBongoSlots();
        }
    }

    function uploadBongoFile(url, fieldName, file, onProgress) {
        return new Promise((resolve, reject) => {
            const csrfToken = pageForm.querySelector('input[name="_token"]').value;
            const formData = new FormData();
            formData.append(fieldName, file);

            bongoUploadsInProgress++;
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            xhr.responseType = 'json';
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);

            if (typeof onProgress === 'function') {
                xhr.upload.addEventListener('progress', (event) => {
                    if (event.lengthComputable && event.total > 0) {
                        onProgress(Math.min(100, Math.round((event.loaded / event.total) * 100)));
                    }
                });
            }

            const finish = () => {
                bongoUploadsInProgress = Math.max(0, bongoUploadsInProgress - 1);
            };

            xhr.addEventListener('load', () => {
                finish();
                if (xhr.status === 200 && xhr.response?.status === 'success') {
                    const path = fieldName === 'video'
                        ? xhr.response.data?.video_path
                        : xhr.response.data?.thumbnail_path;
                    if (path) {
                        resolve(path);
                    } else {
                        reject(new Error('Upload response did not include a file path.'));
                    }
                } else {
                    const message = Object.values(xhr.response?.errors || {}).flat().join(' ')
                        || (xhr.response?.message || 'Upload failed.');
                    reject(new Error(message));
                }
            });
            xhr.addEventListener('error', () => {
                finish();
                reject(new Error('Network error while uploading.'));
            });
            xhr.addEventListener('abort', () => {
                finish();
                reject(new Error('Upload cancelled.'));
            });

            xhr.send(formData);
        });
    }

    if (bongoVideoCount) {
        bongoVideoCount.addEventListener('input', () => {
            const count = parseInt(bongoVideoCount.value, 10);
            if (!Number.isInteger(count) || count < 1 || count > 50 || count === bongoSlots.length) {
                return;
            }
            resizeBongoSlots(count);
        });

        bongoVideoCount.addEventListener('change', () => {
            let count = parseInt(bongoVideoCount.value, 10);
            if (!Number.isInteger(count) || count < 1) {
                count = 1;
            }
            if (count > 50) {
                count = 50;
            }
            bongoVideoCount.value = count;
            if (count !== bongoSlots.length) {
                resizeBongoSlots(count);
            }
        });
    }

    function isBongoSlotIncomplete(slot) {
        return !slot.videoPath || !slot.thumbnailPath;
    }

    function clearFieldErrors() {
        pageForm.querySelectorAll('[data-js-field-error]').forEach((element) => element.remove());
        pageForm.querySelectorAll('[data-js-error-input]').forEach((element) => {
            element.classList.remove('border-red-500');
            element.classList.add('border-gray-300');
            element.removeAttribute('data-js-error-input');
        });
    }

    function showFieldErrors(errors) {
        clearFieldErrors();
        const generalMessages = [];
        const errorTargets = [];

        Object.entries(errors || {}).forEach(([field, messages]) => {
            const message = Array.isArray(messages) ? messages[0] : String(messages);
            const input = pageForm.querySelector('[name="' + field + '"]:not([type="hidden"]):not([type="file"])');

            if (!input) {
                generalMessages.push(message);
                return;
            }

            const errorText = document.createElement('p');
            errorText.dataset.jsFieldError = '';
            errorText.className = 'text-red-600 text-xs font-medium mt-1';
            errorText.textContent = message;

            if (input.type === 'radio' || input.type === 'checkbox') {
                const group = input.closest('label')?.parentElement || input.parentElement;
                group.appendChild(errorText);
                errorTargets.push(group);
                return;
            }

            input.classList.remove('border-gray-300');
            input.classList.add('border-red-500');
            input.dataset.jsErrorInput = '';
            input.insertAdjacentElement('afterend', errorText);
            errorTargets.push(input);
        });

        if (generalMessages.length > 0) {
            setBongoError(generalMessages.join(' '));
            errorTargets.push(bongoSlotsSection);
        } else {
            setBongoError('');
        }

        const firstTarget = errorTargets
            .filter((element) => element && element.offsetParent !== null)
            .sort((a, b) => a.getBoundingClientRect().top - b.getBoundingClientRect().top)[0];

        if (firstTarget) {
            firstTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (typeof firstTarget.focus === 'function' && firstTarget.matches('input, select, textarea')) {
                firstTarget.focus({ preventScroll: true });
            }
        }
    }

    function collectBongoClientErrors() {
        const errors = {};
        const titleField = pageForm.querySelector('[name="title"]');

        if (titleField && titleField.value.trim() === '') {
            errors.title = ['Please enter a page title.'];
        }

        const missingSlots = bongoSlots
            .map((slot, index) => (isBongoSlotIncomplete(slot) ? index + 1 : null))
            .filter((number) => number !== null);

        if (bongoSlots.length === 0) {
            errors.video = ['Please add at least one video slot.'];
        } else if (missingSlots.length > 0) {
            errors.video = ['Missing video or thumbnail in: ' + missingSlots.map((number) => 'Video ' + number).join(', ') + '. Your other uploads are kept.'];
        }

        bongoShowMissing = missingSlots.length > 0;
        renderBongoSlots();

        return errors;
    }

    async function submitBongoForm() {
        const clientErrors = collectBongoClientErrors();
        if (Object.keys(clientErrors).length > 0) {
            showFieldErrors(clientErrors);
            return;
        }

        const submitButton = pageForm.querySelector('button[type="submit"]');
        const originalLabel = submitButton ? submitButton.innerHTML : '';
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Saving...';
        }
        clearFieldErrors();
        setBongoError('');

        try {
            const response = await fetch(pageForm.action, {
                method: 'POST',
                body: new FormData(pageForm),
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json().catch(() => ({}));

            if (response.ok && payload.status === 'success') {
                window.location.href = payload.data?.redirect || '/pages';
                return;
            }

            if (response.status === 419) {
                showFieldErrors({ video: ['Your session expired. Please refresh the page and sign in again.'] });
            } else if (response.status === 422) {
                showFieldErrors(payload.errors || { video: [payload.message || 'Please check the highlighted fields.'] });
            } else {
                showFieldErrors({ video: [payload.message || 'Something went wrong while saving. Your uploads are kept, please try again.'] });
            }
        } catch (error) {
            showFieldErrors({ video: ['Network error while saving. Your uploads are kept, please try again.'] });
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.innerHTML = originalLabel;
            }
        }
    }

    pageForm.addEventListener('input', (event) => {
        const field = event.target;
        if (field.hasAttribute && field.hasAttribute('data-js-error-input')) {
            field.classList.remove('border-red-500');
            field.classList.add('border-gray-300');
            field.removeAttribute('data-js-error-input');
            const next = field.nextElementSibling;
            if (next && next.hasAttribute('data-js-field-error')) {
                next.remove();
            }
        }
    });

    pageForm.addEventListener('submit', (event) => {
        if (uploadInProgress || thumbnailUploadsInProgress > 0 || bongoUploadsInProgress > 0) {
            event.preventDefault();
            if (isBongoTemplate) {
                setBongoError('Please wait for the uploads to finish.');
                bongoSlotsSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                setInspectStatus('Please wait for the uploads to finish.', 'error');
                uploadProgress.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return;
        }

        if (isBongoTemplate) {
            event.preventDefault();
            submitBongoForm();
        }
    });

    if (isBongoTemplate) {
        initBongoSlotsFromExisting(initialVideoPaths, initialThumbnails, initialVideoTitles);
    } else {
        initExistingVideoList();
    }
    @endif


    function syncVideoFields() {
        videoPathInput.value = uploadedVideoPaths[0] || pageVideoPath;
        videoPathsContainer.value = JSON.stringify(uploadedVideoPaths);
        thumbnailsContainer.value = JSON.stringify(uploadedThumbnails);
    }

    function renderVideoList() {
        if (!videoList) {
            return;
        }

        videoList.innerHTML = '';

        if (uploadedVideoPaths.length === 0) {
            videoList.classList.add('hidden');
            return;
        }

        videoList.classList.remove('hidden');

        uploadedVideoPaths.forEach((path, index) => {
            const row = document.createElement('div');
            row.className = 'flex items-center gap-4 p-4 bg-gray-50 border border-gray-200 rounded-lg';

            const thumb = document.createElement('div');
            thumb.className = 'w-20 h-14 rounded-md bg-gray-200 overflow-hidden flex-shrink-0 flex items-center justify-center';

            if (uploadedThumbnails[index]) {
                const img = document.createElement('img');
                img.src = '/storage/' + uploadedThumbnails[index];
                img.alt = 'Thumbnail for Video ' + (index + 1);
                img.className = 'w-full h-full object-cover';
                img.onerror = () => {
                    thumb.innerHTML = '<span class="text-[10px] text-gray-500">Image</span>';
                };
                thumb.appendChild(img);
            } else {
                thumb.innerHTML = '<span class="text-[10px] text-gray-500">No image</span>';
            }

            const info = document.createElement('div');
            info.className = 'min-w-0 flex-1';
            info.innerHTML = '<p class="text-sm font-medium text-gray-900">Video ' + (index + 1) + '</p>'
                + '<p class="text-xs text-gray-500 mt-0.5">' + (uploadedThumbnails[index] ? 'Thumbnail ready' : 'Thumbnail needed') + '</p>';

            const fileInput = document.createElement('input');
            fileInput.type = 'file';
            fileInput.accept = 'image/jpeg,image/png,image/webp';
            fileInput.className = 'hidden';
            fileInput.addEventListener('change', () => {
                if (fileInput.files && fileInput.files[0]) {
                    uploadThumbnail(index, fileInput.files[0]);
                }
            });

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'text-xs font-medium px-3 py-2 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 flex-shrink-0';
            button.textContent = uploadedThumbnails[index] ? 'Change thumbnail' : 'Upload thumbnail';
            button.addEventListener('click', () => fileInput.click());

            row.appendChild(thumb);
            row.appendChild(info);
            row.appendChild(button);
            row.appendChild(fileInput);
            videoList.appendChild(row);
        });
    }

    function uploadThumbnail(index, file) {
        return new Promise((resolve) => {
            const csrfToken = pageForm.querySelector('input[name="_token"]').value;
            const formData = new FormData();
            formData.append('thumbnail', file);

            thumbnailUploadsInProgress++;
            const xhr = new XMLHttpRequest();
            xhr.open('POST', uploadThumbnailUrl);
            xhr.responseType = 'json';
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);

            xhr.addEventListener('load', () => {
                thumbnailUploadsInProgress--;
                if (xhr.status === 200 && xhr.response?.status === 'success') {
                    uploadedThumbnails[index] = xhr.response.data.thumbnail_path;
                    syncVideoFields();
                    renderVideoList();
                    setInspectStatus('✓ Thumbnail uploaded for Video ' + (index + 1), 'ok');
                    resolve(true);
                } else {
                    const message = Object.values(xhr.response?.errors || {}).flat().join(' ')
                        || (xhr.response?.message || 'Thumbnail upload failed.');
                    setInspectStatus('✗ ' + message, 'error');
                    resolve(false);
                }
            });
            xhr.addEventListener('error', () => {
                thumbnailUploadsInProgress--;
                setInspectStatus('✗ Network error while uploading thumbnail.', 'error');
                resolve(false);
            });

            xhr.send(formData);
        });
    }

    function initExistingVideoList() {
        uploadedVideoPaths = Array.isArray(initialVideoPaths) ? initialVideoPaths.slice() : [];
        uploadedThumbnails = Array.isArray(initialThumbnails) ? initialThumbnails.slice() : [];
        while (uploadedThumbnails.length < uploadedVideoPaths.length) {
            uploadedThumbnails.push(null);
        }
        uploadedThumbnails = uploadedThumbnails.slice(0, uploadedVideoPaths.length);
        renderVideoList();
    }

    // Toggle PesaLink account selector based on gateway selection
    const gatewaySelect = document.getElementById('payment_gateway');
    const pesalinkAccountWrapper = document.getElementById('pesalinkAccountWrapper');

    if (gatewaySelect && pesalinkAccountWrapper) {
        gatewaySelect.addEventListener('change', function () {
            if (this.value === 'pesalink') {
                pesalinkAccountWrapper.classList.remove('hidden');
            } else {
                pesalinkAccountWrapper.classList.add('hidden');
            }
        });
    }
</script>
@endsection
