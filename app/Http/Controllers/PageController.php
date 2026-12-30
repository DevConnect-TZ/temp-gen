<?php

namespace App\Http\Controllers;

use App\Models\BucketVideo;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PageController extends Controller
{
    /**
     * Gallery templates whose videos are picked from the shared video bucket.
     */
    private const BUCKET_TEMPLATES = ['template7', 'template8', 'template9'];

    /**
     * Display a listing of pages (admin dashboard).
     */
    public function index()
    {
        $pages = Page::all();

        return view('dashboard.pages.index', ['pages' => $pages]);
    }

    /**
     * Show the form for creating a new page.
     */
    public function create()
    {
        return view('dashboard.pages.create', [
            'bucketVideos' => BucketVideo::query()->latest()->get(),
        ]);
    }

    /**
     * Store a newly created page in storage.
     */
    public function store(Request $request)
    {
        // Validate based on template type
        $rules = [
            'title' => 'required|string|max:255',
            'template' => 'required|in:template1,template2,template3,template4,template5,template6,template7,template8,template9,custom',
            'account_name' => 'nullable|required_if:template,template5|string|max:255',
            'price' => 'nullable|numeric|min:0',
            'payment_gateway' => 'nullable|string|in:sonicpesa,snippe,fastlipa,mobilipa,pesalink',
            'pesalink_account_id' => 'nullable|required_if:payment_gateway,pesalink|exists:pesa_link_accounts,id',
            'payment_delay' => 'nullable|integer|min:0',
        ];
        if (in_array($request->input('template'), ['custom', 'template5', 'template6'], true)) {
            $rules['video'] = 'nullable|file|mimes:mp4,webm,ogv|max:512000'; // 500MB
            $rules['video_path'] = ['required_without_all:video,video_paths', 'nullable', 'string', 'regex:/^videos\/[a-zA-Z0-9_.-]+\.(mp4|webm|ogv)$/'];
            $rules['video_paths'] = ['nullable', 'string', 'json'];
            $rules['thumbnails'] = ['nullable', 'string', 'json'];
        }

        if (in_array($request->input('template'), self::BUCKET_TEMPLATES, true)) {
            $rules = [...$rules, ...$this->bucketVideoRules()];
        }

        $validated = $request->validate($rules);
        $bucketVideoIds = $validated['bucket_video_ids'] ?? [];
        unset($validated['bucket_video_ids']);

        // Generate unique slug
        $baseSlug = Str::slug($request->title);
        $slug = $baseSlug;
        $counter = 1;

        while (Page::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        $validated['slug'] = $slug;
        $validated['is_active'] = $request->has('is_active');

        // Handle video for custom/tiktok/reel templates (immediate upload or fallback direct file)
        if (in_array($request->input('template'), ['custom', 'template5', 'template6'], true)) {
            // Reel pages support multiple videos via a JSON list of stored paths
            $videoPaths = json_decode((string) $request->input('video_paths', ''), true);

            if (is_array($videoPaths) && $videoPaths !== []) {
                foreach ($videoPaths as $videoPath) {
                    if (! is_string($videoPath) || ! Storage::disk('public')->exists($videoPath)) {
                        return $this->failureResponse($request, 'One of the uploaded videos could not be found. Please upload it again.');
                    }
                }

                $validated['videos'] = $videoPaths;
                $validated['video_path'] = $videoPaths[0];
            } else {
                $videoPath = $this->resolveVideoPath($request);

                if ($videoPath === false) {
                    return $this->failureResponse($request, 'The video upload was incomplete or corrupted. Please try again.');
                }

                if ($videoPath !== null) {
                    $validated['video_path'] = $videoPath;
                    $validated['videos'] = [$videoPath];
                }
            }

            if (! empty($validated['videos'])) {
                $thumbnailPaths = $this->resolveThumbnailPaths($request, count($validated['videos']));

                if ($thumbnailPaths === false) {
                    return $this->failureResponse($request, 'One of the uploaded thumbnails could not be found. Please upload it again.');
                }

                if ($thumbnailPaths !== null) {
                    $validated['thumbnails'] = $thumbnailPaths;
                }
            }
        }

        $page = Page::create($validated);

        if ($bucketVideoIds !== []) {
            $this->syncBucketVideos($page, $bucketVideoIds);
        }

        return $this->successResponse($request, 'Page created successfully! Access it at: /'.$slug, $page);
    }

    /**
     * Delete a page.
     */
    public function destroy(Page $page)
    {
        $this->deletePageAndFiles($page);

        return redirect('/pages')->with('success', 'Page deleted successfully!');
    }

    /**
     * Delete several selected pages at once.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'page_ids' => ['required', 'array', 'min:1'],
            'page_ids.*' => ['integer', 'distinct', 'exists:pages,id'],
        ], [
            'page_ids.required' => 'Select at least one page to delete.',
        ]);

        $pages = Page::query()->whereKey($validated['page_ids'])->get();
        $pages->each(fn (Page $page) => $this->deletePageAndFiles($page));

        return redirect('/pages')->with('success', trans_choice(':count page deleted successfully!|:count pages deleted successfully!', $pages->count()));
    }

    /**
     * Toggle page active/inactive status.
     */
    public function toggle(Page $page)
    {
        $page->update(['is_active' => ! $page->is_active]);

        $status = $page->is_active ? 'activated' : 'deactivated';

        return redirect('/pages')->with('success', 'Page '.$status.' successfully!');
    }

    /**
     * Show the form for editing a page.
     */
    public function edit(Page $page)
    {
        $usesBucketPicker = in_array($page->template, self::BUCKET_TEMPLATES, true);

        return view('dashboard.pages.edit', [
            'page' => $page,
            'usesBucketPicker' => $usesBucketPicker,
            'bucketVideos' => $usesBucketPicker ? BucketVideo::query()->latest()->get() : collect(),
            'selectedBucketVideoIds' => $page->bucketVideos->pluck('id')->all(),
            'hasLegacyVideos' => $usesBucketPicker && $this->hasLegacyGalleryUploads($page),
        ]);
    }

    /**
     * Update a page in storage.
     */
    public function update(Request $request, Page $page)
    {
        $rules = [
            'title' => 'required|string|max:255',
            'account_name' => 'nullable|required_if:template,template5|string|max:255',
            'price' => 'nullable|numeric|min:0',
            'payment_gateway' => 'nullable|string|in:sonicpesa,snippe,fastlipa,mobilipa,pesalink',
            'pesalink_account_id' => 'nullable|required_if:payment_gateway,pesalink|exists:pesa_link_accounts,id',
            'payment_delay' => 'nullable|integer|min:0',
        ];

        // Only validate video if custom/tiktok/reel template
        if (in_array($page->template, ['custom', 'template5', 'template6'], true)) {
            $rules['video'] = 'nullable|file|mimes:mp4,webm,ogv|max:512000'; // 500MB
            $rules['video_path'] = ['nullable', 'string', 'regex:/^videos\/[a-zA-Z0-9_.-]+\.(mp4|webm|ogv)$/'];
            $rules['video_paths'] = ['nullable', 'string', 'json'];
            $rules['thumbnails'] = ['nullable', 'string', 'json'];
        }

        $usesBucket = in_array($page->template, self::BUCKET_TEMPLATES, true);

        if ($usesBucket) {
            $rules = [...$rules, ...$this->bucketVideoRules(required: ! $this->hasLegacyGalleryUploads($page))];
        }

        $validated = $request->validate($rules);
        $bucketVideoIds = $validated['bucket_video_ids'] ?? [];
        unset($validated['bucket_video_ids']);
        $validated['is_active'] = $request->has('is_active');

        if ($usesBucket) {
            if ($bucketVideoIds !== []) {
                $this->syncBucketVideos($page, $bucketVideoIds);
                $this->discardLegacyGalleryUploads($page);
            }

            $page->update($validated);

            return $this->successResponse($request, 'Page updated successfully!', $page);
        }

        // Handle video replacement for custom/tiktok/reel templates (immediate upload or fallback direct file)
        if (in_array($page->template, ['custom', 'template5', 'template6'], true)) {
            // Reel pages support multiple videos via a JSON list of stored paths
            $videoPaths = json_decode((string) $request->input('video_paths', ''), true);

            if (is_array($videoPaths) && $videoPaths !== []) {
                foreach ($videoPaths as $videoPath) {
                    if (! is_string($videoPath) || ! Storage::disk('public')->exists($videoPath)) {
                        return $this->failureResponse($request, 'One of the uploaded videos could not be found. Please upload it again.');
                    }
                }

                // Delete old videos no longer referenced
                $oldVideos = collect($page->videos ?? [])->diff($videoPaths);
                foreach ($oldVideos as $oldVideo) {
                    if (Storage::disk('public')->exists($oldVideo)) {
                        Storage::disk('public')->delete($oldVideo);
                    }
                }

                $validated['videos'] = $videoPaths;
                $validated['video_path'] = $videoPaths[0];
            } else {
                $videoPath = $this->resolveVideoPath($request);

                if ($videoPath === false) {
                    return $this->failureResponse($request, 'The video upload was incomplete or corrupted. Please try again.');
                }

                if ($videoPath !== null && $videoPath !== $page->video_path) {
                    // Delete old video if exists
                    if ($page->video_path && Storage::disk('public')->exists($page->video_path)) {
                        Storage::disk('public')->delete($page->video_path);
                    }

                    $validated['video_path'] = $videoPath;
                    $validated['videos'] = [$videoPath];
                }
            }

            if (! empty($validated['videos'])) {
                $thumbnailPaths = $this->resolveThumbnailPaths($request, count($validated['videos']));

                if ($thumbnailPaths === false) {
                    return $this->failureResponse($request, 'One of the uploaded thumbnails could not be found. Please upload it again.');
                }

                if ($thumbnailPaths !== null) {
                    $validated['thumbnails'] = $thumbnailPaths;
                } else {
                    $oldThumbnailsByVideo = [];
                    foreach (($page->videos ?? []) as $oldIndex => $oldVideo) {
                        $oldThumbnailsByVideo[$oldVideo] = ($page->thumbnails ?? [])[$oldIndex] ?? null;
                    }

                    $validated['thumbnails'] = array_map(
                        fn (string $videoPath): ?string => $oldThumbnailsByVideo[$videoPath] ?? null,
                        $validated['videos']
                    );
                }
            }
        }

        $oldThumbnails = collect($page->thumbnails ?? [])->filter()->all();
        $page->update($validated);

        $newThumbnails = collect($page->thumbnails ?? [])->filter()->all();
        foreach (array_diff($oldThumbnails, $newThumbnails) as $oldThumbnail) {
            if (Storage::disk('public')->exists($oldThumbnail)) {
                Storage::disk('public')->delete($oldThumbnail);
            }
        }

        return $this->successResponse($request, 'Page updated successfully!', $page);
    }

    /**
     * Display the specified page (public route).
     */
    public function show(Page $page)
    {
        if (! $page->is_active) {
            abort(404);
        }

        // Handle custom pages with video uploads
        if ($page->template === 'custom') {
            return $this->serveCustomPage($page);
        }

        // Handle TikTok live pages with video uploads
        if ($page->template === 'template5') {
            return $this->serveTikTokLivePage($page);
        }

        // Handle portrait reel pages with video uploads
        if ($page->template === 'template6') {
            return $this->serveReelPage($page);
        }

        // Handle BongoConnection gallery pages with video uploads
        if ($page->template === 'template7') {
            return $this->serveBongoConnectionPage($page);
        }

        // Handle Video Zetu gallery pages with video uploads
        if ($page->template === 'template8') {
            return $this->serveVideoZetuPage($page);
        }

        // Handle Kutombana XXX gallery pages with video uploads
        if ($page->template === 'template9') {
            return $this->serveKutombanaPage($page);
        }

        // Handle preset templates
        $templatePath = resource_path("views/templates/{$page->template}.html");

        if (! file_exists($templatePath)) {
            abort(404, 'Template not found');
        }

        $html = file_get_contents($templatePath);
        $csrfToken = csrf_token();

        // Inject payment system into template
        if ($page->price) {
            // Inject variables early in the head so template scripts can access them
            $variablesJs = "
            <script>
                // Initialize payment variables immediately
                window.pageId = {$page->id};
                window.pagePrice = {$page->price};
                window.csrfTokenValue = '{$csrfToken}';
            </script>";

            $html = str_replace('</head>', $variablesJs.'</head>', $html);

            $paymentJs = "
            <script>
                // SonicPesa Payment Integration - Additional payment handlers
                // Variables already set above in head

                // Fetch the admin-configured return URL dynamically
                async function getUhondoReturnUrl() {
                    try {
                        const response = await fetch('/api/uhondo-access/config', {
                            headers: { 'Accept': 'application/json' },
                        });
                        const data = await response.json();
                        return data.redirect_url || data.return_url || '/';
                    } catch (error) {
                        console.error('Uhondo config error:', error);
                        return '/';
                    }
                }

                async function resolveUhondoAccessUrl(transactionId) {
                    try {
                        const response = await fetch('/api/uhondo-access/create', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-Token': window.csrfTokenValue,
                            },
                            body: JSON.stringify({ transaction_id: String(transactionId) }),
                        });

                        const data = await response.json();

                        if (response.ok && data.status === 'success' && data.access_url) {
                            return data.access_url;
                        }

                        return data.redirect_url || (await getUhondoReturnUrl());
                    } catch (error) {
                        console.error('Uhondo access error:', error);
                        return await getUhondoReturnUrl();
                    }
                }

                // Update hardcoded template amounts with dynamic page price
                document.addEventListener('DOMContentLoaded', function() {
                    // === TEMPLATE1 ===
                    // Update modal heading amount (Lipia TSH 2000/= Kuendelea)
                    const heading = document.querySelector('h4.fw-bold');
                    if (heading && heading.textContent.includes('2000')) {
                        heading.textContent = 'Lipia TSH ' + window.pagePrice + '/= Kuendelea';
                    }
                    
                    // Update amount display in form (Tsh 2000)
                    const amountSpan = document.querySelector('span.fw-bold.text-primary');
                    if (amountSpan && amountSpan.textContent.includes('2000')) {
                        amountSpan.textContent = 'Tsh ' + window.pagePrice;
                    }
                    
                    // Update hidden package input
                    const packageInput = document.getElementById('package3');
                    if (packageInput) {
                        packageInput.value = window.pagePrice;
                    }

                    // === TEMPLATE2 ===
                    // Replace all 'TSH 1000' displays with dynamic price
                    document.querySelectorAll('span.card-price').forEach(el => {
                        if (el.textContent.includes('1000')) {
                            el.textContent = 'TSH ' + window.pagePrice;
                        }
                    });

                    // Replace price-amount display
                    const priceAmountDiv = document.querySelector('.price-amount');
                    if (priceAmountDiv && priceAmountDiv.textContent.includes('1000')) {
                        priceAmountDiv.textContent = 'TSH ' + window.pagePrice;
                    }

                    // Replace hero description amount if it mentions price
                    const heroDesc = document.querySelector('.hero-desc');
                    if (heroDesc && heroDesc.textContent.includes('1000')) {
                        heroDesc.textContent = heroDesc.textContent.replace(/tsh 1000/i, 'tsh ' + window.pagePrice);
                    }

                    // Replace row title amount if it mentions price
                    const rowTitle = document.querySelector('.row-title');
                    if (rowTitle && rowTitle.textContent.includes('1000')) {
                        rowTitle.textContent = rowTitle.textContent.replace(/TSH 1000/i, 'TSH ' + window.pagePrice);
                    }

                    // === TEMPLATE3 ===
                    // Override hardcoded price with dynamic page price
                    if (typeof currentPrice !== 'undefined') {
                        currentPrice = window.pagePrice;
                    }
                    const t3Price = document.getElementById('display-price');
                    if (t3Price) {
                        t3Price.textContent = 'TSh ' + Number(window.pagePrice).toLocaleString();
                    }

                    // Override openPlayer to always use page price and skip external video previews
                    window.openPlayer = function(idx, videoId, price) {
                        currentVideoId = videoId;
                        currentPrice = window.pagePrice;
                        if (t3Price) {
                            t3Price.textContent = 'TSh ' + Number(window.pagePrice).toLocaleString();
                        }
                        togglePay(true);
                    };

                    // Override handlePayment to use Laravel backend with visual feedback
                    window.handlePayment = async function() {
                        const phoneEl = document.getElementById('phone');
                        if (!phoneEl) return;
                        const phone = phoneEl.value.trim();
                        if (!phone || phone.length < 10) {
                            showMsg('Tafadhali weka namba ya simu sahihi', 'error');
                            return;
                        }

                        // Disable button and show spinner immediately
                        const btn = document.getElementById('pay-btn');
                        const btnText = btn?.querySelector('.btn-text');
                        const btnSpinner = btn?.querySelector('.loading-spinner');
                        if (btn) {
                            btn.disabled = true;
                            if (btnText) btnText.style.display = 'none';
                            if (btnSpinner) btnSpinner.style.display = 'inline';
                        }

                        try {
                            const response = await fetch('/api/payments/create-order', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-Token': window.csrfTokenValue,
                                },
                                body: JSON.stringify({
                                    page_id: window.pageId,
                                    buyer_phone: phone,
                                    buyer_name: 'Customer',
                                    buyer_email: 'customer@example.com',
                                }),
                            });

                            const data = await response.json();

                            if (!response.ok || data.status !== 'success') {
                                showMsg(data.message || 'Imeshindwa kuanzisha malipo.', 'error');
                                if (btn) {
                                    btn.disabled = false;
                                    if (btnText) btnText.style.display = 'inline';
                                    if (btnSpinner) btnSpinner.style.display = 'none';
                                }
                                return;
                            }

                            // Show native waiting UI
                            showWaiting(data.data.transaction_id || data.data.order_id);

                            // Poll our Laravel check-status endpoint
                            let pollCount = 0;
                            const maxPolls = 30;
                            const transactionId = data.data.transaction_id;

                            const pollInterval = setInterval(async () => {
                                pollCount++;
                                try {
                                    const statusResponse = await fetch('/api/payments/check-status', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-Token': window.csrfTokenValue,
                                        },
                                        body: JSON.stringify({ transaction_id: transactionId }),
                                    });

                                    const statusData = await statusResponse.json();

                                    if (statusResponse.ok && statusData.status === 'success') {
                                        const status = (statusData.payment_status || '').toUpperCase();

                                        if (status === 'COMPLETED') {
                                            clearInterval(pollInterval);
                                            showSuccess(data.data.order_id || transactionId);
                                            setTimeout(async () => {
                                                window.location.href = await resolveUhondoAccessUrl(transactionId);
                                            }, 2000);
                                            return;
                                        } else if (status === 'CANCELLED' || status === 'FAILED' || status === 'REJECTED') {
                                            clearInterval(pollInterval);
                                            showFailed();
                                            return;
                                        }
                                    }
                                } catch (e) {
                                    console.error('Polling error:', e);
                                }

                                if (pollCount >= maxPolls) {
                                    clearInterval(pollInterval);
                                    showTimeout(transactionId);
                                }
                            }, 3000);

                        } catch (error) {
                            console.error('Payment error:', error);
                            showMsg('Hitilafu ya mtandao. Jaribu tena.', 'error');
                            if (btn) {
                                btn.disabled = false;
                                if (btnText) btnText.style.display = 'inline';
                                if (btnSpinner) btnSpinner.style.display = 'none';
                            }
                        }
                    };

                    // Update amount variable for template2 payment form
                    window.amount = window.pagePrice;
                });

                // Patch the payment form submission
                function handleTemplatePayment(phoneNumber) {
                    if (!phoneNumber || phoneNumber.length < 10) {
                        if (typeof showToastNotification === 'function') {
                            showToastNotification('Invalid Phone', 'Please enter a valid phone number', 'error');
                        } else {
                            alert('Please enter a valid phone number');
                        }
                        return;
                    }

                    createPaymentOrder(phoneNumber);
                }

                async function createPaymentOrder(phoneNumber) {
                    try {
                        const payButton = document.getElementById('payButton');
                        const loadingButton = document.getElementById('loadingButton');
                        
                        if (payButton && loadingButton) {
                            payButton.style.display = 'none';
                            loadingButton.style.display = 'block';
                        }
                        
                        const response = await fetch('/api/payments/create-order', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-Token': window.csrfTokenValue,
                            },
                            body: JSON.stringify({
                                page_id: window.pageId,
                                buyer_phone: phoneNumber,
                                buyer_name: document.getElementById('fullName')?.value || document.getElementById('firstname')?.value || 'Customer',
                                buyer_email: document.getElementById('email')?.value || 'customer@example.com',
                            }),
                        });

                        const data = await response.json();

                        if (!response.ok || data.status !== 'success') {
                            if (typeof showToastNotification === 'function') {
                                showToastNotification('Error', data.message || 'Failed to create payment order', 'error');
                            } else {
                                alert(data.message || 'Failed to create payment order');
                            }
                            if (payButton && loadingButton) {
                                payButton.style.display = 'block';
                                loadingButton.style.display = 'none';
                            }
                            return;
                        }

                        currentTransactionId = data.data.transaction_id;
                        currentOrderId = data.data.order_id || data.data.reference; // Support both gateways
                        if (typeof showToastNotification === 'function') {
                            showToastNotification('Payment Processing', 'Check your phone for payment prompt', 'success');
                            if (typeof showPaymentInstructions === 'function') {
                                showPaymentInstructions();
                            }
                        }
                        
                        // Start polling payment status
                        pollPaymentStatus();
                    } catch (error) {
                        console.error('Payment error:', error);
                        if (typeof showToastNotification === 'function') {
                            showToastNotification('Error', 'Payment error: ' + error.message, 'error');
                        } else {
                            alert('Payment error: ' + error.message);
                        }
                        const payButton = document.getElementById('payButton');
                        const loadingButton = document.getElementById('loadingButton');
                        if (payButton && loadingButton) {
                            payButton.style.display = 'block';
                            loadingButton.style.display = 'none';
                        }
                    }
                }

                function pollPaymentStatus() {
                    let pollCount = 0;
                    const maxPolls = 30; // 1.5 minutes with 3-second intervals

                    pollingInterval = setInterval(async () => {
                        pollCount++;

                        try {
                            const response = await fetch('/api/payments/check-status', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-Token': window.csrfTokenValue,
                                },
                                body: JSON.stringify({ transaction_id: currentTransactionId }),
                            });

                            const data = await response.json();

                            if (response.ok && data.status === 'success') {
                                const status = data.payment_status || data.statusMessage;
                                
                                // Handle both SonicPesa (COMPLETED) and Snippe (completed) status formats
                                if (status === 'COMPLETED' || status === 'completed') {
                                    clearInterval(pollingInterval);
                                    if (typeof showToastNotification === 'function') {
                                        showToastNotification('Success', '✓ Payment successful! Access granted.', 'success');
                                    }
                                    // Close modal and redirect after 2 seconds
                                    setTimeout(() => {
                                        if (typeof downloadModal !== 'undefined') {
                                            downloadModal.hide();
                                        }
                                        resolveUhondoAccessUrl(currentTransactionId).then((accessUrl) => {
                                            window.location.href = accessUrl;
                                        });
                                    }, 2000);
                                    return;
                                } else if (status === 'CANCELLED' || status === 'canceled' || status === 'REJECTED' || status === 'USERCANCELLED') {
                                    clearInterval(pollingInterval);
                                    if (typeof showToastNotification === 'function') {
                                        showToastNotification('Cancelled', 'Payment was cancelled. Please try again.', 'error');
                                    }
                                    return;
                                }
                            }
                        } catch (error) {
                            console.error('Status check error:', error);
                        }

                        if (pollCount >= maxPolls) {
                            clearInterval(pollingInterval);
                            if (typeof showToastNotification === 'function') {
                                showToastNotification('Timeout', 'Payment took too long. Please try again.', 'error');
                            }
                        }
                    }, 3000); // Poll every 3 seconds
                }

                // Intercept form submission for template1
                if (document.getElementById('paymentForm')) {
                    // Neutralize template1's jQuery handler that posts to legacy PHP endpoints
                    if (typeof $ !== 'undefined' && typeof $.fn !== 'undefined') {
                        try { $('#paymentForm').off('submit'); } catch(e) {}
                    }
                    document.getElementById('paymentForm').addEventListener('submit', function(e) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        const phoneNumber = document.getElementById('phoneInput')?.value || '';
                        handleTemplatePayment(phoneNumber);
                    }, true);
                }

                // Intercept form submission for template2
                if (document.getElementById('emailInput')) {
                    const originalProcessPayment = window.processPayment;
                    window.processPayment = async function() {
                        const phoneNumber = document.getElementById('phoneInput')?.value || '';
                        if (phoneNumber) {
                            handleTemplatePayment(phoneNumber);
                        }
                    };
                }

                // Auto-show payment modal using template's native function
                setTimeout(() => {
                    if (typeof downloadModal !== 'undefined') {
                        // template1 Bootstrap modal
                        downloadModal.show();
                    }
                    // template2 has its own modal logic - only opens when user plays video for 5 seconds
                }, 6000); // 6 seconds delay
            </script>";

            $html = str_replace('</body>', $paymentJs.'</body>', $html);
        }

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Serve custom pages with uploaded video
     */
    private function serveCustomPage(Page $page)
    {
        $videoUrl = $page->video_path ? route('api.page-videos.stream', $page, false) : null;
        $price = $page->price ?? 0;
        $formattedPrice = number_format((float) $price);
        $gateway = $page->payment_gateway ?? 'stripe';
        $csrfToken = csrf_token();
        $paymentDelay = ($page->payment_delay ?? 0) > 0 ? $page->payment_delay : 4;
        $paymentDelayMs = $paymentDelay * 1000;

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{$csrfToken}">
    <title>{$page->title}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow: hidden;
        }

        .video {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            object-fit: cover;
            z-index: -1;
        }

        /* Payment Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.30);
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .pm-card {
            background: #fff;
            border-radius: 28px;
            box-shadow: 0 24px 80px rgba(0,0,0,0.35);
            overflow: hidden;
            width: 100%;
            max-width: 440px;
            max-height: 92vh;
            overflow-y: auto;
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .pay-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            padding: 22px 24px 18px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .pay-header::before {
            content: '';
            position: absolute;
            top: -40px;
            right: -40px;
            width: 120px;
            height: 120px;
            background: rgba(255,255,255,0.04);
            border-radius: 50%;
        }

        .pay-header::after {
            content: '';
            position: absolute;
            bottom: -30px;
            left: -30px;
            width: 90px;
            height: 90px;
            background: rgba(255,255,255,0.04);
            border-radius: 50%;
        }

        .pay-header h2 {
            font-size: 17px;
            font-weight: 800;
            color: #fff;
            letter-spacing: 0.3px;
            margin-bottom: 4px;
            position: relative;
            z-index: 1;
        }

        .price-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 50px;
            padding: 6px 18px;
            margin-top: 8px;
            position: relative;
            z-index: 1;
        }

        .price-tag .amount {
            font-size: 26px;
            font-weight: 800;
            color: #4ade80;
            letter-spacing: -0.5px;
        }

        .price-tag .currency {
            font-size: 13px;
            font-weight: 600;
            color: rgba(255,255,255,0.6);
        }

        .perks {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            padding: 14px 18px 0;
        }

        .perk {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            background: #f8faff;
            border: 1px solid #e8edf8;
            border-radius: 12px;
            padding: 9px 11px;
        }

        .perk-icon { font-size: 17px; flex-shrink: 0; margin-top: 1px; }
        .perk-text { font-size: 11px; font-weight: 600; color: #374151; line-height: 1.4; }

        .networks-label {
            font-size: 11px;
            font-weight: 700;
            color: #9ca3af;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            text-align: center;
            margin: 14px 0 8px;
        }

        .networks {
            display: flex;
            justify-content: center;
            gap: 6px;
            padding: 0 18px;
            flex-wrap: wrap;
        }

        .net {
            display: flex;
            align-items: center;
            gap: 5px;
            border-radius: 9px;
            padding: 6px 10px;
            font-size: 11px;
            font-weight: 700;
            border: 1.5px solid;
            white-space: nowrap;
        }

        .net-mpesa { background: #fff0f0; border-color: #e60026; color: #b0001d; }
        .net-mpesa .nd { background: #e60026; }
        .net-tigo { background: #f0f4ff; border-color: #0057a8; color: #003d7a; }
        .net-tigo .nd { background: #0057a8; }
        .net-airtel { background: #fff4f0; border-color: #e5251d; color: #a81a14; }
        .net-airtel .nd { background: #e5251d; }
        .net-halo { background: #fff8f0; border-color: #f7941d; color: #b5690d; }
        .net-halo .nd { background: #f7941d; }
        .nd { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }

        .form-area { padding: 14px 18px 18px; }

        .phone-wrap { position: relative; margin-bottom: 13px; }

        .phone-prefix {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .phone-flag { font-size: 17px; }
        .phone-sep { width: 1px; height: 16px; background: #d1d5db; margin: 0 4px; }

        .phone-inp {
            width: 100%;
            border: 2px solid #e5e7eb;
            border-radius: 13px;
            padding: 14px 14px 14px 86px;
            font-size: 17px;
            font-family: inherit;
            font-weight: 600;
            color: #111;
            background: #f9fafb;
            outline: none;
            transition: all 0.2s;
            letter-spacing: 0.5px;
        }

        .phone-inp:focus {
            border-color: #16a34a;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(22,163,74,0.1);
        }

        .phone-inp::placeholder {
            color: #d1d5db;
            font-weight: 400;
            font-size: 14px;
            letter-spacing: 0;
        }

        .pay-btn {
            width: 100%;
            border: none;
            border-radius: 13px;
            background: linear-gradient(135deg, #16a34a 0%, #15803d 100%);
            color: #fff;
            font-family: inherit;
            font-size: 16px;
            font-weight: 800;
            padding: 16px;
            cursor: pointer;
            box-shadow: 0 8px 24px rgba(22,163,74,0.35);
            transition: all 0.25s;
            position: relative;
            overflow: hidden;
        }

        .pay-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.15), transparent);
            transition: left 0.5s;
        }

        .pay-btn:hover::before { left: 100%; }

        .pay-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 32px rgba(22,163,74,0.45);
        }

        .pay-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .load-btn {
            width: 100%;
            height: 54px;
            border: none;
            border-radius: 13px;
            background: linear-gradient(135deg, #16a34a, #15803d);
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 24px rgba(22,163,74,0.35);
        }

        .spin {
            width: 24px;
            height: 24px;
            border: 3px solid rgba(255,255,255,0.3);
            border-top: 3px solid #fff;
            border-radius: 50%;
            animation: sp 0.7s linear infinite;
        }

        .sec-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-top: 11px;
            font-size: 12px;
            color: #9ca3af;
        }

        #pi { display: none; padding: 22px; }

        .pi-spinner {
            width: 50px;
            height: 50px;
            border: 5px solid #f0fdf4;
            border-top: 5px solid #16a34a;
            border-radius: 50%;
            animation: sp 0.8s linear infinite;
            margin: 0 auto 16px;
        }

        #pi h4 {
            font-size: 18px;
            font-weight: 800;
            color: #111;
            text-align: center;
            margin-bottom: 5px;
        }

        #pi p {
            font-size: 13px;
            color: #6b7280;
            text-align: center;
            margin-bottom: 18px;
        }

        .ii {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            background: #f0fdf4;
            border-radius: 11px;
            border-left: 4px solid #16a34a;
            margin-bottom: 9px;
        }

        .ii-ic { font-size: 24px; flex-shrink: 0; }
        .ii-tx { font-size: 13px; font-weight: 600; color: #166534; }

        .ld {
            display: inline-flex;
            gap: 4px;
            align-items: center;
            margin-left: 5px;
            vertical-align: middle;
        }

        .ld span {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #16a34a;
            animation: bounce 1.2s infinite;
        }

        .ld span:nth-child(2) { animation-delay: 0.2s; }
        .ld span:nth-child(3) { animation-delay: 0.4s; }

        @keyframes sp { to { transform: rotate(360deg); } }
        @keyframes bounce { 0%, 80%, 100% { transform: scale(0.6); } 40% { transform: scale(1); } }

        @media (max-width: 480px) {
            .perks { grid-template-columns: 1fr; }
            .pay-header h2 { font-size: 15px; }
            .price-tag .amount { font-size: 22px; }
        }

        .message-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1001;
        }

        .message {
            background: white;
            border-radius: 8px;
            padding: 15px 20px;
            margin-bottom: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid;
            animation: slideInRight 0.3s ease;
        }

        .message.success { border-left-color: #28a745; }
        .message.error { border-left-color: #dc3545; }
        .message.info { border-left-color: #17a2b8; }

        @keyframes slideInRight {
            from { transform: translateX(100%); }
            to { transform: translateX(0); }
        }
    </style>
</head>
<body>
    <video class="video" autoplay loop muted playsinline preload="auto">
        <source src="{$videoUrl}" type="video/mp4">
        Your browser does not support the video tag.
    </video>

    <!-- Payment Modal -->
    <div id="paymentModal" class="modal">
        <div class="pm-card">
            <!-- Step 1: Payment Form -->
            <div id="dc">
                <div class="pay-header">
                    <h2 id="modalTitle">🔥 LIPIA TSH {$formattedPrice}/= KUENDELEA</h2>
                    <div class="price-tag">
                        <span class="currency">TSh</span>
                        <span class="amount" id="modalPrice">{$formattedPrice}</span>
                        <span class="currency">tu!</span>
                    </div>
                </div>

                <div class="perks">
                    <div class="perk"><span class="perk-icon">🎬</span><span class="perk-text">Video za moto za bongo</span></div>
                    <div class="perk"><span class="perk-icon">👥</span><span class="perk-text">Groups za wakubwa TZ</span></div>
                    <div class="perk"><span class="perk-icon">📱</span><span class="perk-text">Video 20+ kila siku</span></div>
                    <div class="perk"><span class="perk-icon">📞</span><span class="perk-text">Video call inapatikana</span></div>
                </div>

                <div class="networks-label">Lipa kupitia</div>
                <div class="networks">
                    <div class="net net-mpesa"><span class="nd"></span>M-Pesa</div>
                    <div class="net net-tigo"><span class="nd"></span>Mixx by Yas</div>
                    <div class="net net-airtel"><span class="nd"></span>Airtel Money</div>
                    <div class="net net-halo"><span class="nd"></span>Halopesa</div>
                </div>

                <div class="form-area">
                    <form id="paymentForm">
                        <input type="hidden" name="package" value="{$price}">
                        <input type="hidden" name="page_id" value="{$page->id}">
                        <input type="hidden" name="gateway" value="{$gateway}">
                        <div class="phone-wrap">
                            <div class="phone-prefix">
                                <span class="phone-flag">🇹🇿</span>
                                <span class="phone-sep"></span>
                            </div>
                            <input
                                type="tel"
                                id="phoneInput"
                                name="phone"
                                class="phone-inp"
                                placeholder="07XX XXX XXX"
                                pattern="[0-9\+\-\(\) ]{10,15}"
                                minlength="10"
                                maxlength="15"
                                inputmode="tel"
                                required
                                autocomplete="tel"
                            >
                        </div>
                        <button type="submit" class="pay-btn" id="payBtn">
                            <span class="btn-text" id="payBtnText">💳 LIPIA TSh {$formattedPrice} SASA</span>
                        </button>
                        <div class="load-btn" id="lb"><div class="spin"></div></div>
                        <div class="sec-note">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2">
                                <rect x="3" y="11" width="18" height="11" rx="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            Malipo salama • SSL Encrypted • PesaLink
                        </div>
                    </form>
                </div>
            </div>

            <!-- Step 2: Payment Instructions -->
            <div id="pi">
                <div class="pi-spinner"></div>
                <h4>Endelea kulipa... 💚</h4>
                <p>Tafadhali kamilisha malipo kwa simu yako</p>
                <div class="ii"><span class="ii-ic">📱</span><span class="ii-tx">Angalia simu yako kwa USSD prompt</span></div>
                <div class="ii"><span class="ii-ic">🔑</span><span class="ii-tx">Weka PIN yako kukamilisha</span></div>
                <div class="ii"><span class="ii-ic">⏳</span><span class="ii-tx">Inasubiri uthibitisho <span class="ld"><span></span><span></span><span></span></span></span></div>
            </div>
        </div>
    </div>

    <!-- Messages -->
    <div id="messageContainer" class="message-container"></div>

    <script>
        const paymentModal = document.getElementById('paymentModal');
        const paymentForm = document.getElementById('paymentForm');
        const payBtn = document.getElementById('payBtn');
        const phoneInput = document.getElementById('phoneInput');
        const messageContainer = document.getElementById('messageContainer');

        function syncModalContent() {
            const amount = Number({$price}).toLocaleString('en-US');
            const modalTitle = document.getElementById('modalTitle');
            const modalPrice = document.getElementById('modalPrice');
            const payBtnText = document.getElementById('payBtnText');

            if (modalTitle) {
                modalTitle.textContent = '🔥 LIPIA TSH ' + amount + '/= KUENDELEA';
            }

            if (modalPrice) {
                modalPrice.textContent = amount;
            }

            if (payBtnText) {
                payBtnText.textContent = '💳 LIPIA TSh ' + amount + ' SASA';
            }
        }

        function showPI() {
            document.getElementById('dc').style.display = 'none';
            document.getElementById('pi').style.display = 'block';
        }

        function showDC() {
            document.getElementById('pi').style.display = 'none';
            document.getElementById('dc').style.display = 'block';
        }

    function openPaymentModal() {
            syncModalContent();
            paymentModal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
            phoneInput.focus();
        }

        function closePaymentModal() {
            paymentModal.style.display = 'none';
            document.body.style.overflow = 'auto';
            resetForm();
        }

        // Modal cannot be closed by clicking outside
        // Event handler removed

        // Modal cannot be closed by Escape key
        // Event handler removed

        // Video plays for the page's configured delay, then the payment modal pops up
        document.addEventListener('DOMContentLoaded', function() {
            syncModalContent();
            setTimeout(function() {
                openPaymentModal();
            }, {$paymentDelayMs});
        });

        paymentForm.addEventListener('submit', handlePayment);

        async function resolveUhondoAccessUrl(transactionId) {
            try {
                const response = await fetch('/api/uhondo-access/create', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ transaction_id: transactionId }),
                });

                const data = await response.json();

                if (response.ok && data.status === 'success' && data.access_url) {
                    return data.access_url;
                }

                return data.redirect_url || 'https://uhondo.site/';
            } catch (error) {
                console.error('Uhondo access error:', error);
                return 'https://uhondo.site/';
            }
        }

        function resetForm() {
            paymentForm.reset();
            setPayButtonState(false);
            showDC();
            clearMessages();
        }

        async function handlePayment(event) {
            event.preventDefault();

            const phoneNumber = phoneInput.value.trim();
            const pageId = paymentForm.querySelector('input[name="page_id"]').value;

            if (!phoneNumber || phoneNumber.length < 10) {
                showMessage('Please enter a valid phone number (10-15 digits)', 'error');
                return;
            }

            setPayButtonState(true);
            clearMessages();

            try {
                // Step 1: Create payment order
                showMessage('Creating payment order...', 'info');
                
                const createResponse = await fetch('/api/payments/create-order', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({
                        page_id: pageId,
                        buyer_phone: phoneNumber,
                    }),
                });

                const createData = await createResponse.json();

                if (!createResponse.ok || createData.status !== 'success') {
                    showMessage(createData.message || 'Failed to create payment order', 'error');
                    setPayButtonState(false);
                    return;
                }

                const transactionId = createData.data.transaction_id;
                showMessage('Check your phone for USSD payment prompt...', 'info');
                showPI();
                
                // Step 2: Poll payment status every 4 seconds
                let statusCheckCount = 0;
                const maxAttempts = 30; // Poll for max 2 minutes (30 * 4 seconds)
                
                const statusInterval = setInterval(async () => {
                    statusCheckCount++;

                    try {
                        const statusResponse = await fetch('/api/payments/check-status', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                            body: JSON.stringify({ transaction_id: transactionId }),
                        });

                        // Check if response is valid JSON
                        if (!statusResponse.headers.get('content-type')?.includes('application/json')) {
                            console.error('Invalid response type:', statusResponse.headers.get('content-type'));
                            return;
                        }

                        const statusData = await statusResponse.json();

                        if (statusResponse.ok && statusData.status === 'success') {
                            const paymentStatus = (statusData.payment_status || '').toUpperCase();

                            if (paymentStatus === 'COMPLETED') {
                                clearInterval(statusInterval);
                                showMessage('✓ Payment successful! Access granted.', 'success');
                                setPayButtonState(false);
                                setTimeout(async () => {
                                    closePaymentModal();
                                    window.location.href = await resolveUhondoAccessUrl(transactionId);
                                }, 1500);
                                return;
                            } else if (paymentStatus === 'CANCELLED' || paymentStatus === 'REJECTED' || paymentStatus === 'USERCANCELLED') {
                                clearInterval(statusInterval);
                                showMessage('Payment was cancelled or rejected. Please try again.', 'error');
                                setPayButtonState(false);
                                showDC();
                                return;
                            }
                            // PENDING or INPROGRESS - keep polling
                        }
                    } catch (error) {
                        console.error('Status check error:', error);
                        // Continue polling on error
                    }

                    // Stop polling after max attempts
                    if (statusCheckCount >= maxAttempts) {
                        clearInterval(statusInterval);
                        showMessage('Payment is taking too long. Please check your phone and try again.', 'error');
                        setPayButtonState(false);
                        showDC();
                    }
                }, 4000); // Poll every 4 seconds

            } catch (error) {
                console.error('Payment error:', error);
                showMessage('Payment error: ' + error.message, 'error');
                setPayButtonState(false);
            }
        }

        function setPayButtonState(loading) {
            const lb = document.getElementById('lb');

            if (loading) {
                payBtn.disabled = true;
                payBtn.style.display = 'none';
                lb.style.display = 'flex';
            } else {
                payBtn.disabled = false;
                payBtn.style.display = 'block';
                lb.style.display = 'none';
            }
        }

        function showMessage(text, type = 'info') {
            const message = document.createElement('div');
            message.className = `message \${type}`;
            message.textContent = text;
            
            messageContainer.appendChild(message);
            
            setTimeout(() => {
                if (message.parentNode) {
                    message.remove();
                }
            }, 4000);
        }

        function clearMessages() {
            messageContainer.innerHTML = '';
        }
    </script>
</body>
</html>
HTML;

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Serve a TikTok-style live page with the uploaded video, a mocked
     * live audience (views, joining users, likes) and the uploader's
     * account name shown at the top right like TikTok LIVE.
     */
    private function serveTikTokLivePage(Page $page)
    {
        $videoUrl = $page->video_path ? route('api.page-videos.stream', $page, false) : null;
        $price = $page->price ?? 0;
        $formattedPrice = number_format((float) $price);
        $accountName = $page->account_name ?: $page->title;
        $accountNameJs = json_encode($accountName, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
        $gateway = $page->payment_gateway ?? 'stripe';
        $csrfToken = csrf_token();
        $paymentDelay = ($page->payment_delay ?? 0) > 0 ? $page->payment_delay : 4;
        $paymentDelayMs = $paymentDelay * 1000;

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{$csrfToken}">
    <title>{$page->title}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            height: 100%;
            overflow: hidden;
            background: #000;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        .live-stage {
            position: fixed;
            inset: 0;
            background: #000;
        }

        .live-video {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: contain;
            z-index: 1;
        }

        .live-gradient {
            position: absolute;
            inset: 0;
            z-index: 2;
            pointer-events: none;
            background: linear-gradient(180deg, rgba(0,0,0,0.45) 0%, transparent 25%, transparent 70%, rgba(0,0,0,0.55) 100%);
        }

        /* Top bar */
        .top-bar {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            z-index: 3;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 14px;
        }

        .live-pill {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(0,0,0,0.45);
            border-radius: 999px;
            padding: 6px 14px;
        }

        .live-pill .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #fe2c55;
            animation: pulse 1.2s infinite;
        }

        .live-pill .live-text {
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .viewer-count {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #fff;
            font-size: 12px;
            font-weight: 600;
        }

        .viewer-count svg {
            flex-shrink: 0;
        }

        /* Account name top-right like TikTok LIVE */
        .host-chip {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(0,0,0,0.45);
            border-radius: 999px;
            padding: 6px 8px 6px 14px;
            max-width: 55vw;
        }

        .host-chip .host-name {
            color: #fff;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .host-chip .host-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, #fe2c55, #ff6b6b);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            flex-shrink: 0;
            border: 2px solid #fff;
        }

        .host-chip .plus {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #fe2c55;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 18px;
            font-weight: 700;
            flex-shrink: 0;
        }

        /* Right rail - joining users + actions */
        .right-rail {
            position: absolute;
            right: 10px;
            bottom: 0;
            top: 64px;
            z-index: 4;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
            gap: 16px;
            pointer-events: none;
        }

        .join-stack {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }

        .join-avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            border: 2px solid #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.4);
            animation: popIn 0.5s ease;
            transform-origin: center bottom;
        }

        .join-avatar.fade-out {
            animation: fadeSlide 0.6s ease forwards;
        }

        .action-btn {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            background: rgba(255,255,255,0.14);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2px;
            color: #fff;
            font-size: 20px;
            pointer-events: auto;
            cursor: pointer;
            user-select: none;
            border: none;
            font-family: inherit;
            transition: transform 0.1s;
        }

        .action-btn:active {
            transform: scale(0.85);
        }

        .action-btn .badge {
            font-size: 10px;
            font-weight: 700;
        }

        .like-btn .heart-burst {
            position: absolute;
            font-size: 28px;
            pointer-events: none;
            animation: floatUp 1.2s ease forwards;
        }

        /* Bottom area - comments + input */
        .bottom-area {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 4;
            padding: 0 12px 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .comments {
            display: flex;
            flex-direction: column;
            gap: 6px;
            max-height: 34vh;
            overflow: hidden;
        }

        .comment {
            align-self: flex-start;
            max-width: 78%;
            background: rgba(0,0,0,0.35);
            border-radius: 12px;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #fff;
            line-height: 1.35;
            animation: slideUp 0.4s ease;
        }

        .comment .c-name {
            font-weight: 700;
            margin-right: 6px;
            color: #f7f7f8;
        }

        .comment .c-host {
            color: #fff;
            font-weight: 700;
            background: rgba(254,44,85,0.9);
            border-radius: 4px;
            padding: 0 4px;
            margin-right: 6px;
            font-size: 11px;
        }

        .comment .c-text {
            color: #f5f5f5;
        }

        .comment .c-join {
            display: flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
        }

        .comment .c-join .mini-avatar {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: 700;
            color: #fff;
            flex-shrink: 0;
        }

        .gift-banner {
            align-self: flex-start;
            background: linear-gradient(90deg, rgba(254,44,85,0.85), rgba(255,107,107,0.85));
            border-radius: 12px;
            padding: 6px 12px;
            font-size: 12.5px;
            color: #fff;
            font-weight: 600;
            animation: slideUp 0.4s ease;
        }

        .live-input {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.12);
            border-radius: 999px;
            padding: 8px 14px;
        }

        .live-input input {
            flex: 1;
            background: transparent;
            border: none;
            outline: none;
            color: #fff;
            font-size: 14px;
            font-family: inherit;
        }

        .live-input input::placeholder {
            color: rgba(255,255,255,0.7);
        }

        .live-input .send-btn {
            background: #fe2c55;
            color: #fff;
            border: none;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }

        /* Floating hearts */
        .floating-heart {
            position: absolute;
            bottom: 60px;
            right: 60px;
            font-size: 30px;
            z-index: 5;
            animation: floatUp 1.6s ease forwards;
            pointer-events: none;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(0.85); }
        }

        @keyframes popIn {
            0% { transform: scale(0) translateY(20px); opacity: 0; }
            60% { transform: scale(1.15) translateY(-4px); opacity: 1; }
            100% { transform: scale(1) translateY(0); opacity: 1; }
        }

        @keyframes fadeSlide {
            0% { opacity: 1; transform: translateY(0); }
            100% { opacity: 0; transform: translateY(-30px); }
        }

        @keyframes floatUp {
            0% { transform: translateY(0) scale(0.8); opacity: 0; }
            15% { opacity: 1; }
            100% { transform: translateY(-120px) scale(1.1); opacity: 0; }
        }

        @keyframes slideUp {
            from { transform: translateY(12px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* Payment Modal - TikTok-style dark bottom sheet */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.72);
            align-items: flex-end;
            justify-content: center;
            padding: 0;
        }

        .pm-card {
            background: #16181d;
            border-radius: 24px 24px 0 0;
            box-shadow: 0 -16px 60px rgba(0,0,0,0.6);
            overflow: hidden;
            width: 100%;
            max-width: 520px;
            max-height: 92vh;
            overflow-y: auto;
            animation: modalSlideUp 0.35s cubic-bezier(0.16, 1, 0.3, 1);
            scrollbar-width: none;
        }

        .pm-card::-webkit-scrollbar { display: none; }

        @keyframes modalSlideUp {
            from { transform: translateY(100%); }
            to { transform: translateY(0); }
        }

        .sheet-grabber {
            width: 44px;
            height: 5px;
            border-radius: 3px;
            background: rgba(255,255,255,0.22);
            margin: 10px auto 0;
        }

        .pay-header {
            background: linear-gradient(135deg, #fe2c55 0%, #ff4d6d 60%, #7c2d5b 130%);
            padding: 18px 24px 20px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .pay-header::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 140px;
            height: 140px;
            background: rgba(255,255,255,0.08);
            border-radius: 50%;
        }

        .pay-header::after {
            content: '';
            position: absolute;
            bottom: -60px;
            left: -60px;
            width: 160px;
            height: 160px;
            background: rgba(0,0,0,0.12);
            border-radius: 50%;
        }

        .live-badge-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-bottom: 8px;
            position: relative;
            z-index: 1;
        }

        .live-badge-row .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #fff;
            animation: pulse 1.2s infinite;
        }

        .live-badge-row .live-tag {
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .pay-header h2 {
            font-size: 19px;
            font-weight: 800;
            color: #fff;
            letter-spacing: 0.3px;
            margin-bottom: 4px;
            position: relative;
            z-index: 1;
        }

        .pay-header .unlock-sub {
            font-size: 12px;
            color: rgba(255,255,255,0.85);
            position: relative;
            z-index: 1;
            margin-bottom: 10px;
        }

        .price-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(0,0,0,0.25);
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: 50px;
            padding: 6px 18px;
            position: relative;
            z-index: 1;
        }

        .price-tag .amount {
            font-size: 26px;
            font-weight: 800;
            color: #fff;
            letter-spacing: -0.5px;
        }

        .price-tag .currency {
            font-size: 13px;
            font-weight: 600;
            color: rgba(255,255,255,0.75);
        }

        .perks {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            padding: 14px 18px 0;
        }

        .perk {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            background: #20242b;
            border: 1px solid #2a2f38;
            border-radius: 12px;
            padding: 9px 11px;
        }

        .perk-icon { font-size: 17px; flex-shrink: 0; margin-top: 1px; }
        .perk-text { font-size: 11px; font-weight: 600; color: #d1d5db; line-height: 1.4; }

        .networks-label {
            font-size: 11px;
            font-weight: 700;
            color: #8b919c;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            text-align: center;
            margin: 14px 0 8px;
        }

        .networks {
            display: flex;
            justify-content: center;
            gap: 6px;
            padding: 0 18px;
            flex-wrap: wrap;
        }

        .net {
            display: flex;
            align-items: center;
            gap: 5px;
            border-radius: 9px;
            padding: 6px 10px;
            font-size: 11px;
            font-weight: 700;
            border: 1.5px solid;
            white-space: nowrap;
            color: #e5e7eb;
        }

        .net-mpesa { background: rgba(230,0,38,0.12); border-color: #e60026; }
        .net-tigo { background: rgba(0,87,168,0.14); border-color: #1a73c4; }
        .net-airtel { background: rgba(229,37,29,0.12); border-color: #e5251d; }
        .net-halo { background: rgba(247,148,29,0.12); border-color: #f7941d; }
        .nd { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; background: currentColor; }

        .form-area { padding: 14px 18px 22px; }

        .phone-wrap { position: relative; margin-bottom: 13px; }

        .phone-prefix {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .phone-flag { font-size: 17px; }
        .phone-sep { width: 1px; height: 16px; background: #3a404a; margin: 0 4px; }

        .phone-inp {
            width: 100%;
            border: 2px solid #2a2f38;
            border-radius: 13px;
            padding: 14px 14px 14px 86px;
            font-size: 17px;
            font-family: inherit;
            font-weight: 600;
            color: #fff;
            background: #20242b;
            outline: none;
            transition: all 0.2s;
            letter-spacing: 0.5px;
        }

        .phone-inp::placeholder { color: #6b7280; font-weight: 400; }

        .phone-inp:focus {
            border-color: #fe2c55;
            background: #20242b;
            box-shadow: 0 0 0 4px rgba(254,44,85,0.15);
        }

        .pay-btn {
            width: 100%;
            border: none;
            border-radius: 13px;
            background: linear-gradient(135deg, #fe2c55 0%, #ff6b6b 100%);
            color: #fff;
            font-family: inherit;
            font-size: 16px;
            font-weight: 800;
            padding: 16px;
            cursor: pointer;
            box-shadow: 0 8px 24px rgba(254,44,85,0.4);
            transition: all 0.25s;
            position: relative;
            overflow: hidden;
        }

        .pay-btn:disabled { opacity: 0.7; cursor: not-allowed; }

        .load-btn {
            width: 100%;
            height: 54px;
            border-radius: 13px;
            background: linear-gradient(135deg, #fe2c55, #ff6b6b);
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 24px rgba(254,44,85,0.4);
        }

        .spin {
            width: 24px;
            height: 24px;
            border: 3px solid rgba(255,255,255,0.3);
            border-top: 3px solid #fff;
            border-radius: 50%;
            animation: sp 0.7s linear infinite;
        }

        @keyframes sp { to { transform: rotate(360deg); } }

        .sec-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-top: 11px;
            font-size: 12px;
            color: #8b919c;
        }

        #pi { display: none; padding: 24px 22px 26px; }

        .pi-spinner {
            width: 50px;
            height: 50px;
            border: 5px solid rgba(254,44,85,0.15);
            border-top: 5px solid #fe2c55;
            border-radius: 50%;
            animation: sp 0.8s linear infinite;
            margin: 0 auto 16px;
        }

        #pi h4 {
            font-size: 18px;
            font-weight: 800;
            color: #fff;
            text-align: center;
            margin-bottom: 5px;
        }

        #pi p {
            font-size: 13px;
            color: #9ca3af;
            text-align: center;
            margin-bottom: 18px;
        }

        .ii {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 14px;
            background: #20242b;
            border-radius: 11px;
            border-left: 4px solid #fe2c55;
            margin-bottom: 9px;
        }

        .ii-ic { font-size: 24px; flex-shrink: 0; }
        .ii-tx { font-size: 13px; font-weight: 600; color: #e5e7eb; }

        .ld {
            display: inline-flex;
            gap: 4px;
            align-items: center;
            margin-left: 5px;
            vertical-align: middle;
        }

        .ld span {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #fe2c55;
            animation: bounce 1.2s infinite;
        }

        .ld span:nth-child(2) { animation-delay: 0.2s; }
        .ld span:nth-child(3) { animation-delay: 0.4s; }

        @keyframes bounce { 0%, 80%, 100% { transform: scale(0.6); } 40% { transform: scale(1); } }

        .message-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1001;
        }

        .message {
            background: white;
            border-radius: 8px;
            padding: 15px 20px;
            margin-bottom: 10px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid;
            animation: slideInRight 0.3s ease;
        }

        .message.success { border-left-color: #28a745; }
        .message.error { border-left-color: #dc3545; }
        .message.info { border-left-color: #17a2b8; }

        @keyframes slideInRight {
            from { transform: translateX(100%); }
            to { transform: translateX(0); }
        }
    </style>
</head>
<body>
    <div class="live-stage">
        <video class="live-video" autoplay loop muted playsinline preload="auto">
            <source src="{$videoUrl}" type="video/mp4">
            Your browser does not support the video tag.
        </video>
        <div class="live-gradient"></div>

        <!-- Top bar -->
        <div class="top-bar">
            <div class="live-pill">
                <span class="dot"></span>
                <span class="live-text">LIVE</span>
                <span class="viewer-count" id="viewerCount">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
                    <span id="viewerValue">1.2K</span>
                </span>
            </div>

            <!-- Uploader account name, top-right like TikTok LIVE -->
            <div class="host-chip" id="hostChip">
                <span class="host-name" id="hostName">{$accountName}</span>
                <span class="host-avatar" id="hostAvatar">@</span>
                <span class="plus">+</span>
            </div>
        </div>

        <!-- Right rail: joining users + actions -->
        <div class="right-rail">
            <div class="join-stack" id="joinStack"></div>
            <button class="action-btn" id="likeBtn" title="Like">
                <span class="heart-burst" style="display:none">❤️</span>
                <span>❤️</span>
                <span class="badge" id="likeCount">128</span>
            </button>
            <button class="action-btn" title="Gift">
                <span>🎁</span>
                <span class="badge">Gifts</span>
            </button>
            <button class="action-btn" title="Share">
                <span>↗️</span>
            </button>
        </div>

        <!-- Bottom area -->
        <div class="bottom-area">
            <div class="comments" id="comments"></div>
            <div class="live-input">
                <input id="chatInput" type="text" placeholder="Say something...">
                <button class="send-btn" id="sendBtn">➤</button>
            </div>
        </div>
    </div>

    <!-- Payment Modal -->
    <div id="paymentModal" class="modal">
        <div class="pm-card">
            <div class="sheet-grabber"></div>
            <div id="dc">
                <div class="pay-header">
                    <div class="live-badge-row">
                        <span class="live-dot"></span>
                        <span class="live-tag">LIVE UNLOCK</span>
                    </div>
                    <h2 id="modalTitle">Unlock this LIVE</h2>
                    <div class="unlock-sub" id="modalSub">Join the live now</div>
                    <div class="price-tag">
                        <span class="currency">TSh</span>
                        <span class="amount" id="modalPrice">{$formattedPrice}</span>
                        <span class="currency">tu!</span>
                    </div>
                </div>

                <div class="perks">
                    <div class="perk"><span class="perk-icon">🎬</span><span class="perk-text">Video za moto za bongo</span></div>
                    <div class="perk"><span class="perk-icon">👥</span><span class="perk-text">Groups za wakubwa TZ</span></div>
                    <div class="perk"><span class="perk-icon">📱</span><span class="perk-text">Video 20+ kila siku</span></div>
                    <div class="perk"><span class="perk-icon">📞</span><span class="perk-text">Video call inapatikana</span></div>
                </div>

                <div class="networks-label">Lipa kupitia</div>
                <div class="networks">
                    <div class="net net-mpesa"><span class="nd"></span>M-Pesa</div>
                    <div class="net net-tigo"><span class="nd"></span>Mixx by Yas</div>
                    <div class="net net-airtel"><span class="nd"></span>Airtel Money</div>
                    <div class="net net-halo"><span class="nd"></span>Halopesa</div>
                </div>

                <div class="form-area">
                    <form id="paymentForm">
                        <input type="hidden" name="package" value="{$price}">
                        <input type="hidden" name="page_id" value="{$page->id}">
                        <input type="hidden" name="gateway" value="{$gateway}">
                        <div class="phone-wrap">
                            <div class="phone-prefix">
                                <span class="phone-flag">🇹🇿</span>
                                <span class="phone-sep"></span>
                            </div>
                            <input type="tel" id="phoneInput" name="phone" class="phone-inp" placeholder="07XX XXX XXX"
                                pattern="[0-9\+\-\(\) ]{10,15}" minlength="10" maxlength="15" inputmode="tel"
                                required autocomplete="tel">
                        </div>
                        <button type="submit" class="pay-btn" id="payBtn">
                            <span class="btn-text" id="payBtnText">💳 Unlock for TSh {$formattedPrice}</span>
                        </button>
                        <div class="load-btn" id="lb"><div class="spin"></div></div>
                        <div class="sec-note">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2">
                                <rect x="3" y="11" width="18" height="11" rx="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            Malipo salama • SSL Encrypted • PesaLink
                        </div>
                    </form>
                </div>
            </div>

            <div id="pi">
                <div class="pi-spinner"></div>
                <h4>Endelea kulipa... 💚</h4>
                <p>Tafadhali kamilisha malipo kwa simu yako</p>
                <div class="ii"><span class="ii-ic">📱</span><span class="ii-tx">Angalia simu yako kwa USSD prompt</span></div>
                <div class="ii"><span class="ii-ic">🔑</span><span class="ii-tx">Weka PIN yako kukamilisha</span></div>
                <div class="ii"><span class="ii-ic">⏳</span><span class="ii-tx">Inasubiri uthibitisho <span class="ld"><span></span><span></span><span></span></span></span></div>
            </div>
        </div>
    </div>

    <div id="messageContainer" class="message-container"></div>

    <script>
        const hostName = {$accountNameJs};
        const hostAvatar = document.getElementById('hostAvatar');
        hostAvatar.textContent = hostName.charAt(0).toUpperCase();

        const AVATAR_COLORS = ['#fe2c55', '#25f4ee', '#7c4dff', '#f7941d', '#22c55e', '#3b82f6', '#ec4899', '#f59e0b'];
        const MOCK_NAMES = ['Juma', 'Asha', 'Neema', 'Baraka', 'Zawadi', 'Moses', 'Rehema', 'Kelvin', 'Amina', 'Daudi', 'Grace', 'Emmanuel', 'Pendo', 'Salim', 'Joyce', 'Frank', 'Hawa', 'Lucas', 'Mariamu', 'Erick', 'Brenda'];
        const MOCK_COMMENTS = [
            'Tuko wengi kwa content ya wakubwa 🔞', 'Hii video ya watu wazima inapendeza 🔥', 'Na support content hii 🙌', 'Mimi nipo hapa kwa wakubwa tu 🔞',
            'Content 18+ ni moto 🔥🔥', 'Naomba video za wakubwa zaidi', 'Hii account ina content nzuri sana', 'Support wakubwa wote!',
            'Ukipost video ya wakubwa nishikilie 💯', 'Content hii ni ya watu wazima tu', 'Mkuu tupe zile za moto za wakubwa', '18+ content ni bora kabisa',
            'Na follow kwa content za wakubwa', 'Wewe ni king wa content ya watu wazima 👑', 'Video hii ya wakubwa ni kali', 'Na support kwa pesa kaa 💸',
            'Tufungulie zile video za wakubwa', 'Content 18+ ndiyo bora', 'Wakubwa wote wapo hapa 🔞', 'Hii ni live bora ya watu wazima',
            'Nitumie namba yako', 'Nitumie inbox', 'Mmoja aje dm', 'Kubbke', 'Oyaah sio pw', 'Utamu tu', 'Aibu utaona wewe',
        ];
        const GIFT_MESSAGES = [
            { emoji: '🎁', text: 'sent Gift' },
            { emoji: '🌹', text: 'sent Rose' },
            { emoji: '👑', text: 'sent Crown' },
            { emoji: '🚀', text: 'sent Rocket' },
            { emoji: '💎', text: 'sent Diamond' },
        ];

        // Random per-user base values so every visitor sees a different live
        let baseViews;
        try {
            baseViews = parseInt(localStorage.getItem('ttlive_views_' + window.location.pathname), 10);
            if (isNaN(baseViews)) {
                baseViews = 300 + Math.floor(Math.random() * 4800);
                localStorage.setItem('ttlive_views_' + window.location.pathname, String(baseViews));
            }
        } catch (e) {
            baseViews = 300 + Math.floor(Math.random() * 4800);
        }

        let views = baseViews;
        let likes = Math.floor(Math.random() * 500) + 50;

        const viewerValue = document.getElementById('viewerValue');
        const likeCount = document.getElementById('likeCount');

        function formatCount(n) {
            if (n >= 1000000) return (n / 1000000).toFixed(1) + 'M';
            if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
            return String(n);
        }

        function updateViewers() {
            viewerValue.textContent = formatCount(views);
        }

        function updateLikes() {
            likeCount.textContent = formatCount(likes);
        }

        updateViewers();
        updateLikes();

        // Live viewer count drifts up over time
        setInterval(function () {
            views += Math.floor(Math.random() * 4);
            updateViewers();
        }, 3000);

        // Mock users joining
        const joinStack = document.getElementById('joinStack');
        const comments = document.getElementById('comments');

        function randomColor() {
            return AVATAR_COLORS[Math.floor(Math.random() * AVATAR_COLORS.length)];
        }

        function randomName() {
            return MOCK_NAMES[Math.floor(Math.random() * MOCK_NAMES.length)];
        }

        function addJoiningUser() {
            const name = randomName();
            const avatar = document.createElement('div');
            avatar.className = 'join-avatar';
            avatar.style.background = randomColor();
            avatar.textContent = name.charAt(0);
            joinStack.appendChild(avatar);

            const joinMsg = document.createElement('div');
            joinMsg.className = 'comment';
            joinMsg.innerHTML = '<span class="c-join"><span class="mini-avatar" style="background:' + randomColor() + '">' + name.charAt(0) + '</span> <span class="c-name">' + name + '</span> joined</span>';
            comments.appendChild(joinMsg);
            trimComments();

            setTimeout(function () {
                avatar.classList.add('fade-out');
                setTimeout(function () { avatar.remove(); }, 600);
            }, 3000 + Math.random() * 2000);

            views += 1;
            updateViewers();
        }

        // Seed a few initial comments
        function seedComment() {
            const name = randomName();
            const text = MOCK_COMMENTS[Math.floor(Math.random() * MOCK_COMMENTS.length)];
            const comment = document.createElement('div');
            comment.className = 'comment';
            comment.innerHTML = '<span class="c-name" style="color:' + randomColor() + '">' + name + '</span><span class="c-text">' + text + '</span>';
            comments.appendChild(comment);
            trimComments();
        }

        // Random comments + joins every few seconds
        setInterval(function () {
            const r = Math.random();
            if (r < 0.3) {
                addJoiningUser();
            } else {
                seedComment();
            }
        }, 2600);

        // Occasional gift banner
        setInterval(function () {
            const giver = randomName();
            const gift = GIFT_MESSAGES[Math.floor(Math.random() * GIFT_MESSAGES.length)];
            const banner = document.createElement('div');
            banner.className = 'gift-banner';
            banner.textContent = gift.emoji + ' ' + giver + ' ' + gift.text;
            comments.appendChild(banner);
            trimComments();
        }, 9000);

        function trimComments() {
            while (comments.children.length > 30) {
                comments.firstChild.remove();
            }
        }

        // Likes
        const likeBtn = document.getElementById('likeBtn');
        likeBtn.addEventListener('click', function () {
            likes += 1;
            updateLikes();
            spawnHeart();
        });

        function spawnHeart() {
            const heart = document.createElement('div');
            heart.className = 'floating-heart';
            heart.textContent = ['❤️', '🔥', '👍', '💜'][Math.floor(Math.random() * 4)];
            heart.style.right = (30 + Math.random() * 60) + 'px';
            heart.style.fontSize = (24 + Math.random() * 20) + 'px';
            document.body.appendChild(heart);
            setTimeout(function () { heart.remove(); }, 1700);
        }

        // Likes keep growing all the time, with periodic heart bursts
        setInterval(function () {
            const burst = 1 + Math.floor(Math.random() * 4);
            likes += burst;
            updateLikes();
            for (let i = 0; i < burst; i++) {
                setTimeout(spawnHeart, i * 180);
            }
        }, 2500);

        // Chat input
        const chatInput = document.getElementById('chatInput');
        const sendBtn = document.getElementById('sendBtn');

        function sendOwnMessage() {
            const value = chatInput.value.trim();
            if (!value) return;
            const comment = document.createElement('div');
            comment.className = 'comment';
            comment.innerHTML = '<span class="c-host">You</span><span class="c-text">' + value.replace(/</g, '&lt;') + '</span>';
            comments.appendChild(comment);
            trimComments();
            chatInput.value = '';
        }

        sendBtn.addEventListener('click', sendOwnMessage);
        chatInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') sendOwnMessage();
        });

        // Trying to write a comment instantly opens the payment modal,
        // while liking stays free for the viewer.
        chatInput.addEventListener('focus', function () {
            chatInput.blur();
            openPaymentModal();
        });

        // Seed initial activity
        for (let i = 0; i < 5; i++) seedComment();

        // === Payment flow (same as custom template) ===
        const paymentModal = document.getElementById('paymentModal');
        const paymentForm = document.getElementById('paymentForm');
        const payBtn = document.getElementById('payBtn');
        const phoneInput = document.getElementById('phoneInput');
        const messageContainer = document.getElementById('messageContainer');

        function syncModalContent() {
            const amount = Number({$price}).toLocaleString('en-US');
            document.getElementById('modalTitle').textContent = 'Unlock this LIVE';
            document.getElementById('modalSub').textContent = 'TSh ' + amount + '/= to join ' + hostName;
            document.getElementById('modalPrice').textContent = amount;
            document.getElementById('payBtnText').textContent = '💳 Unlock for TSh ' + amount;
        }

        function showPI() {
            document.getElementById('dc').style.display = 'none';
            document.getElementById('pi').style.display = 'block';
        }

        function showDC() {
            document.getElementById('pi').style.display = 'none';
            document.getElementById('dc').style.display = 'block';
        }

        function openPaymentModal() {
            syncModalContent();
            paymentModal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
            phoneInput.focus();
        }

        function closePaymentModal() {
            paymentModal.style.display = 'none';
            document.body.style.overflow = 'auto';
            resetForm();
        }

        document.addEventListener('DOMContentLoaded', function () {
            syncModalContent();
            setTimeout(function () {
                openPaymentModal();
            }, {$paymentDelayMs});
        });

        async function resolveUhondoAccessUrl(transactionId) {
            try {
                const response = await fetch('/api/uhondo-access/create', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({ transaction_id: transactionId }),
                });
                const data = await response.json();
                if (response.ok && data.status === 'success' && data.access_url) {
                    return data.access_url;
                }
                return data.redirect_url || 'https://uhondo.site/';
            } catch (error) {
                return 'https://uhondo.site/';
            }
        }

        function resetForm() {
            paymentForm.reset();
            setPayButtonState(false);
            showDC();
            clearMessages();
        }

        async function handlePayment(event) {
            event.preventDefault();
            const phoneNumber = phoneInput.value.trim();
            const pageId = paymentForm.querySelector('input[name="page_id"]').value;

            if (!phoneNumber || phoneNumber.length < 10) {
                showMessage('Please enter a valid phone number (10-15 digits)', 'error');
                return;
            }

            setPayButtonState(true);
            clearMessages();

            try {
                showMessage('Creating payment order...', 'info');
                const createResponse = await fetch('/api/payments/create-order', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    },
                    body: JSON.stringify({
                        page_id: pageId,
                        buyer_phone: phoneNumber,
                    }),
                });

                const createData = await createResponse.json();

                if (!createResponse.ok || createData.status !== 'success') {
                    showMessage(createData.message || 'Failed to create payment order', 'error');
                    setPayButtonState(false);
                    return;
                }

                const transactionId = createData.data.transaction_id;
                showMessage('Check your phone for USSD payment prompt...', 'info');
                showPI();

                let statusCheckCount = 0;
                const maxAttempts = 30;

                const statusInterval = setInterval(async () => {
                    statusCheckCount++;
                    try {
                        const statusResponse = await fetch('/api/payments/check-status', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                            body: JSON.stringify({ transaction_id: transactionId }),
                        });

                        if (!statusResponse.headers.get('content-type')?.includes('application/json')) {
                            return;
                        }

                        const statusData = await statusResponse.json();

                        if (statusResponse.ok && statusData.status === 'success') {
                            const paymentStatus = (statusData.payment_status || '').toUpperCase();

                            if (paymentStatus === 'COMPLETED') {
                                clearInterval(statusInterval);
                                showMessage('✓ Payment successful! Access granted.', 'success');
                                setPayButtonState(false);
                                setTimeout(async () => {
                                    closePaymentModal();
                                    window.location.href = await resolveUhondoAccessUrl(transactionId);
                                }, 1500);
                                return;
                            } else if (paymentStatus === 'CANCELLED' || paymentStatus === 'REJECTED' || paymentStatus === 'USERCANCELLED') {
                                clearInterval(statusInterval);
                                showMessage('Payment was cancelled or rejected. Please try again.', 'error');
                                setPayButtonState(false);
                                showDC();
                                return;
                            }
                        }
                    } catch (error) {
                        // Continue polling on error
                    }

                    if (statusCheckCount >= maxAttempts) {
                        clearInterval(statusInterval);
                        showMessage('Payment is taking too long. Please check your phone and try again.', 'error');
                        setPayButtonState(false);
                        showDC();
                    }
                }, 4000);
            } catch (error) {
                showMessage('Payment error: ' + error.message, 'error');
                setPayButtonState(false);
            }
        }

        function setPayButtonState(loading) {
            const lb = document.getElementById('lb');
            if (loading) {
                payBtn.disabled = true;
                payBtn.style.display = 'none';
                lb.style.display = 'flex';
            } else {
                payBtn.disabled = false;
                payBtn.style.display = 'block';
                lb.style.display = 'none';
            }
        }

        function showMessage(text, type) {
            type = type || 'info';
            const message = document.createElement('div');
            message.className = 'message ' + type;
            message.textContent = text;
            messageContainer.appendChild(message);
            setTimeout(function () {
                if (message.parentNode) {
                    message.remove();
                }
            }, 4000);
        }

        function clearMessages() {
            messageContainer.innerHTML = '';
        }

        paymentForm.addEventListener('submit', handlePayment);
    </script>
</body>
</html>
HTML;

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Serve the Video Zetu (template8) gallery page with uploaded videos and thumbnails.
     */
    private function serveVideoZetuPage(Page $page)
    {
        $videos = collect($page->galleryVideoPaths())->filter();
        if ($videos->isEmpty() && $page->video_path) {
            $videos = collect([$page->video_path]);
        }

        $videoUrls = $videos->keys()->map(function (int $index) use ($page): string {
            return route('api.page-videos.stream', [$page, 'index' => $index], false);
        });

        $thumbnailPaths = collect($page->galleryThumbnailPaths())->values();
        $cardsHtml = '';

        $featureHtml = '';

        foreach ($videoUrls->values() as $index => $videoUrl) {
            $number = $index + 1;
            $videoTitle = $this->videoDisplayTitle($page, $index);
            $thumbnailPath = $thumbnailPaths->get($index);
            $thumbnailUrl = route('api.page-thumbnails.show', [$page, 'index' => $index], false);
            $hasThumbnail = is_string($thumbnailPath) && $thumbnailPath !== '';
            $mediaHtml = $hasThumbnail
                ? '<img class="thumbnail" src="'.$thumbnailUrl.'" alt="'.$videoTitle.'" loading="lazy">'
                : '<video class="thumbnail" src="'.$videoUrl.'#t=0.1" muted playsinline preload="metadata"></video>';

            if ($index === 0) {
                $featureMedia = $hasThumbnail
                    ? '<img class="feature-media" src="'.$thumbnailUrl.'" alt="'.$videoTitle.'">'
                    : '<video class="feature-media" src="'.$videoUrl.'#t=0.1" muted playsinline preload="metadata"></video>';
                $featureHtml = '<section class="feature">'
                    .'<button type="button" class="feature-frame" id="featureButton" aria-label="Cheza '.$videoTitle.'">'
                    .$featureMedia
                    .'<span class="play-disc play-disc-lg"><i class="fa-solid fa-play"></i></span>'
                    .'<span class="feature-expand" aria-hidden="true"><i class="fa-solid fa-expand"></i></span>'
                    .'</button>'
                    .'<h2 class="feature-title">'.$videoTitle.'</h2>'
                    .'</section>';
            }

            $cardsHtml .= '<article class="video-card" data-video="'.$videoUrl.'" data-title="'.$videoTitle.'">'
                .'<button type="button" class="video-card-button" data-video-id="'.$number.'">'
                .'<div class="thumbnail-wrapper">'
                .$mediaHtml
                .'<span class="play-disc"><i class="fa-solid fa-play"></i></span>'
                .'<span class="duration-pill" hidden></span>'
                .'</div>'
                .'<h3 class="video-title">'.$videoTitle.'</h3>'
                .'</button>'
                .'</article>';
        }

        if ($cardsHtml === '') {
            $cardsHtml = '<div class="empty-message">Hakuna video bado.</div>';
        }

        $price = $page->price ?? 0;
        $formattedPrice = number_format((float) $price);
        $csrfToken = csrf_token();
        $pageTitle = e($page->title);
        $pageId = $page->id;
        $pinWaitCss = $this->pinWaitingStyles(['accent' => '#d0021b', 'text' => '#ffffff', 'muted' => '#aaaaaa', 'screen' => '#101010', 'track' => '#303030', 'success' => '#3ddc84', 'fail' => '#ff4d5e']);
        $pinWaitHtml = $this->pinWaitingMarkup('paymentWaiting', 'paymentCountdown', 'paymentProgress');
        $pinWaitJs = $this->pinWaitingScript();
        $previewSeconds = ($page->payment_delay ?? 0) > 0 ? (int) $page->payment_delay : 3;
        $previewMilliseconds = $previewSeconds * 1000;

        $html = <<<HTML
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#000000">
    <meta name="csrf-token" content="{$csrfToken}">
    <title>{$pageTitle}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root{
            --background:#000000;--surface:#181818;--surface-soft:#272727;--border:#303030;
            --text:#ffffff;--muted:#aaaaaa;--accent:#d0021b;--accent-dark:#a80015;
            --success:#3ddc84;--wa:#00b83f;--radius:12px;
        }
        *{box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{margin:0;padding-bottom:110px;background:var(--background);color:var(--text);font-family:"Noto Sans","Segoe UI",Arial,Helvetica,sans-serif;-webkit-user-select:none;user-select:none}
        body.modal-open{overflow:hidden}
        button,input{font:inherit}
        button{color:inherit}
        a{color:inherit}
        img{display:block;max-width:100%}
        .page-shell{width:min(100% - 28px,1200px);margin:0 auto}
        .is-hidden{display:none!important}

        .topbar{position:sticky;top:0;z-index:100;background:#000}
        .topbar-inner{display:flex;align-items:center;justify-content:space-between;min-height:76px;gap:16px}
        .brand{display:inline-flex;align-items:center;gap:8px;color:#fff;text-decoration:none;font-size:22px;font-weight:900;letter-spacing:-.01em;text-transform:uppercase;min-width:0}
        .brand-icon{color:var(--accent);font-size:20px;flex-shrink:0}
        .brand-text{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .search-box{display:flex;align-items:center;gap:10px;width:min(480px,52%);height:44px;padding:0 18px;border:1px solid #4a4a4a;border-radius:999px;background:#1f1f1f;color:#ddd}
        .search-box input{width:100%;border:0;outline:0;background:transparent;color:#fff;font-size:15px}
        .search-box input::placeholder{color:#ddd}

        .feature{width:min(100%,880px);margin:0 auto 18px}
        .feature-frame{position:relative;display:block;width:100%;aspect-ratio:16/9;padding:0;overflow:hidden;border:0;border-radius:14px;background:#111;cursor:pointer}
        .feature-media{width:100%;height:100%;object-fit:cover}
        .feature-expand{position:absolute;right:16px;bottom:14px;color:#fff;font-size:20px;text-shadow:0 1px 4px rgba(0,0,0,.6)}
        .feature-title{margin:14px 2px 0;font-size:20px;font-weight:800;line-height:1.3}

        .play-disc{position:absolute;left:50%;top:50%;z-index:2;display:grid;place-items:center;width:40px;height:40px;border-radius:50%;background:var(--accent);color:#fff;font-size:15px;transform:translate(-50%,-50%);box-shadow:0 4px 14px rgba(0,0,0,.35);transition:transform .15s ease}
        .play-disc i{margin-left:3px}
        .play-disc-lg{width:76px;height:76px;font-size:28px}
        .feature-frame:hover .play-disc,.video-card:hover .play-disc{transform:translate(-50%,-50%) scale(1.08)}

        .video-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:18px 18px;padding-bottom:30px}
        .video-card{min-width:0}
        .video-card-button{display:block;width:100%;padding:0;border:0;background:transparent;color:inherit;cursor:pointer;text-align:left}
        .thumbnail-wrapper{position:relative;overflow:hidden;aspect-ratio:16/9;border-radius:var(--radius);background:#1a1a1a}
        .thumbnail{width:100%;height:100%;object-fit:cover}
        .duration-pill{position:absolute;right:7px;bottom:7px;z-index:2;padding:2px 6px;border-radius:6px;background:rgba(0,0,0,.78);color:#fff;font-size:13px;font-weight:800}
        .video-title{display:-webkit-box;overflow:hidden;margin:8px 2px 0;font-size:14px;line-height:1.3;font-weight:800;-webkit-line-clamp:2;-webkit-box-orient:vertical}
        .empty-message{padding:80px 20px;color:var(--muted);text-align:center;grid-column:1/-1}

        .whatsapp-badge{border:0;cursor:pointer;font:inherit;position:fixed;left:50%;bottom:10px;z-index:900;display:flex;align-items:center;justify-content:center;gap:14px;width:min(620px,calc(100% - 20px));min-height:54px;padding:6px 16px;border-radius:8px;background:var(--wa);color:#fff;text-decoration:none;transform:translateX(-50%);box-shadow:0 6px 24px rgba(0,0,0,.45)}
        .whatsapp-badge-icon{font-size:22px}
        .whatsapp-badge-copy{display:flex;flex-direction:column;align-items:center;line-height:1.15}
        .whatsapp-badge-copy strong{font-size:20px;font-weight:900}
        .whatsapp-badge-copy small{font-size:12px;font-weight:700}

        .payment-modal{position:fixed;inset:0;z-index:1000;display:none;align-items:center;justify-content:center;padding:18px}
        .payment-modal.open{display:flex}
        .payment-modal-backdrop{position:absolute;inset:0;background:rgba(0,0,0,.84)}
        .payment-dialog{position:relative;z-index:1;width:min(100%,520px);max-height:calc(100vh - 36px);overflow-y:auto;padding:26px;border:1px solid var(--border);border-radius:18px;background:var(--surface)}
        .payment-close{position:absolute;top:14px;right:14px;display:grid;place-items:center;width:40px;height:40px;border:0;border-radius:50%;background:var(--surface-soft);cursor:pointer}
        .payment-label{display:inline-flex;align-items:center;gap:7px;color:#ff7892;font-size:12px;font-weight:800}
        .payment-dialog h2{margin:12px 50px 8px 0;font-size:27px;line-height:1.25}
        .payment-dialog h3{margin:0 0 6px;font-size:15px}
        .payment-dialog h4{margin:0 0 12px;font-size:14px;font-weight:600;color:#ffd0d8}
        .payment-dialog p{color:var(--muted);line-height:1.6}
        .responsive-img{width:100%;max-width:500px;height:auto;margin:14px auto 18px}
        .payment-field label{display:block;margin-bottom:8px;font-size:13px;font-weight:700}
        .input-shell{display:flex;align-items:center;gap:10px;padding:0 13px;border:1px solid var(--border);border-radius:12px;background:#101010}
        .input-shell input{width:100%;min-height:50px;border:0;outline:0;background:transparent;color:#fff}
        .payment-message{min-height:22px;margin-top:12px;color:#ff9caf;font-size:13px;line-height:1.45}
        .payment-message.ok{color:var(--success)}
        .payment-submit{width:100%;min-height:52px;border:0;border-radius:12px;background:var(--accent);color:#fff;cursor:pointer;font-weight:800}
        .payment-submit:disabled{opacity:.55;cursor:not-allowed}

        .preview-overlay{position:fixed;inset:0;z-index:1200;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;padding:20px;background:rgba(0,0,0,.95)}
        .preview-close{position:absolute;top:16px;right:16px;display:flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:50%;border:1px solid rgba(255,255,255,.25);background:rgba(255,255,255,.1);color:#fff;font-size:24px;line-height:1;cursor:pointer}
        .preview-head{display:flex;align-items:center;gap:10px;color:#fff;font-size:14px;font-weight:800}
        .preview-label{padding:4px 8px;border-radius:8px;background:var(--accent);font-size:9px;font-weight:900;letter-spacing:.15em}
        .preview-video{width:100%;max-width:900px;max-height:72vh;border-radius:20px;background:#000;object-fit:contain;box-shadow:0 24px 60px rgba(0,0,0,.5)}

        @media (max-width:1050px){.video-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
        @media (max-width:820px){.video-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
        @media (max-width:600px){
            .page-shell{width:min(100% - 20px,1200px)}
            .topbar-inner{min-height:58px;gap:10px}
            .brand{font-size:16px}
            .search-box{width:auto;flex:1;max-width:190px;height:40px;padding:0 12px}
            .video-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 10px}
            .feature-title{font-size:17px}
            .play-disc-lg{width:46px;height:46px;font-size:18px}
            .video-title{font-size:13px}
            .whatsapp-badge-copy strong{font-size:18px}
            .payment-dialog{padding:22px 16px}
        }
        {$pinWaitCss}
    </style>
</head>
<body>

<header class="topbar">
    <div class="page-shell topbar-inner">
        <a href="/{$page->slug}" class="brand">
            <i class="fa-solid fa-play brand-icon"></i>
            <span class="brand-text">{$pageTitle}</span>
        </a>
        <label class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" id="videoSearch" placeholder="Tafuta video..." autocomplete="off">
        </label>
    </div>
</header>

<main class="page-shell">
    {$featureHtml}

    <section id="videoFeed" class="video-grid">
        {$cardsHtml}
    </section>
</main>

<button type="button" class="whatsapp-badge" data-open-payment aria-label="Jiunge WhatsApp">
    <span class="whatsapp-badge-icon"><i class="fa-brands fa-whatsapp"></i></span>
    <span class="whatsapp-badge-copy">
        <strong>Jiunge WhatsApp</strong>
        <small>Pata namba za wachumba mikoa yote</small>
    </span>
</button>

<div id="previewOverlay" class="preview-overlay is-hidden">
    <button type="button" class="preview-close" onclick="closePreview()" aria-label="Funga">&times;</button>
    <div class="preview-head">
        <span id="previewTitle"></span>
    </div>
    <video id="previewVideo" class="preview-video" playsinline preload="auto"></video>
</div>

<div id="paymentModal" class="payment-modal" aria-hidden="true">
    <div class="payment-modal-backdrop" data-close-payment></div>
    <div class="payment-dialog" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
        <button type="button" class="payment-close" data-close-payment aria-label="Funga">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div>
            <span class="payment-label">
                <i class="fa-solid fa-crown"></i>
                Ufikiaji maalum
            </span>

            <h2 id="paymentTitle">USIBAKI NYUMA! LIPIA TSH {$formattedPrice}/=</h2>
            <h3>**LIPIA KUTAZAMA VIDEO UIPENDAYO.</h3>
            <h4>**KONEKSHENI ZOTE ZIPO.</h4>

            <p>Weka namba yako ya simu kisha thibitisha malipo kwenye simu yako.</p>

            <form id="paymentForm">
                <img src="https://uchingu.site/images_pay/TZ.png" class="responsive-img" alt="Mitandao ya Tanzania">

                <div class="payment-field">
                    <label for="phoneInput">Weka namba yako ya simu</label>
                    <div class="input-shell">
                        <i class="fa-solid fa-mobile-screen-button"></i>
                        <input type="tel" id="phoneInput" placeholder="0677XXXXXX" inputmode="tel" autocomplete="tel" required>
                    </div>
                </div>

                <div id="paymentMessage" class="payment-message" aria-live="polite"></div>

                <button type="submit" id="paymentSubmitButton" class="payment-submit">
                    <i class="fa-solid fa-shield-halved"></i>
                    Endelea na malipo
                </button>
            </form>
            {$pinWaitHtml}
        </div>
    </div>
</div>

<script>
    var pageId = {$pageId};
    var pagePrice = {$price};
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    var previewOverlay = document.getElementById('previewOverlay');
    var previewVideo = document.getElementById('previewVideo');
    var previewTitle = document.getElementById('previewTitle');
    var previewTimer = null;

    var modal = document.getElementById('paymentModal');
    var paymentForm = document.getElementById('paymentForm');
    var phoneField = document.getElementById('phoneInput');
    var paymentMessage = document.getElementById('paymentMessage');
    var paymentSubmitButton = document.getElementById('paymentSubmitButton');
    var pollingInterval = null;
    var paymentWaiting = document.getElementById('paymentWaiting');
    var paymentCountdown = document.getElementById('paymentCountdown');
    var paymentProgress = document.getElementById('paymentProgress');
{$pinWaitJs}
    var countdownInterval = null;
    var activeTransactionId = null;

    function startPreview(card) {
        var url = card.dataset.video;
        if (!url) {
            openPaymentModal();
            return;
        }

        previewTitle.textContent = card.dataset.title || '';
        previewOverlay.classList.remove('is-hidden');
        previewVideo.src = url;
        try {
            previewVideo.currentTime = 0;
        } catch (error) {}
        previewVideo.muted = false;

        var playPromise = previewVideo.play();
        if (playPromise && playPromise.catch) {
            playPromise.catch(function () {
                previewVideo.muted = true;
                previewVideo.play().catch(function () {});
            });
        }

        if (previewTimer) {
            clearTimeout(previewTimer);
        }
        previewTimer = setTimeout(function () {
            finishPreview();
            openPaymentModal();
        }, {$previewMilliseconds});
    }

    function finishPreview() {
        if (previewTimer) {
            clearTimeout(previewTimer);
            previewTimer = null;
        }
        try {
            previewVideo.pause();
            previewVideo.currentTime = 0;
        } catch (error) {}
        previewOverlay.classList.add('is-hidden');
    }

    function closePreview() {
        finishPreview();
    }

    function openPaymentModal() {
        if (!modal) return;
        paymentMessage.textContent = '';
        paymentMessage.className = 'payment-message';
        if (!activeTransactionId) {
            paymentSubmitButton.disabled = false;
            if (paymentWaiting.classList.contains('is-failed')) {
                resetPaymentForm();
            }
        }
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        window.setTimeout(function () {
            phoneField?.focus();
        }, 100);
    }

    function closePaymentModal() {
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
    }

    function showPaymentMessage(text, ok) {
        paymentMessage.textContent = text;
        paymentMessage.className = 'payment-message' + (ok ? ' ok' : '');
    }

    function normalizePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        if (value.length === 9) value = '0' + value;
        if (value.length === 10 && value[0] === '7') value = '0' + value;
        return value;
    }

    function validatePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        return value.length === 9 || value.length === 10;
    }

    async function resolveUhondoAccessUrl(transactionId) {
        try {
            const response = await fetch('/api/uhondo-access/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ transaction_id: String(transactionId) }),
            });
            const data = await response.json();
            if (response.ok && data.status === 'success' && data.access_url) {
                return data.access_url;
            }
            return data.redirect_url || 'https://uhondo.site/';
        } catch (error) {
            console.error('Uhondo access error:', error);
            return 'https://uhondo.site/';
        }
    }

    function stopPolling() {
        if (pollingInterval) {
            clearInterval(pollingInterval);
            pollingInterval = null;
        }
        if (countdownInterval) {
            clearInterval(countdownInterval);
            countdownInterval = null;
        }
    }

    function setPaymentBusy(busy) {
        paymentSubmitButton.disabled = busy;
    }

    async function initiatePayment() {
        var value = phoneField.value.trim();
        if (!validatePhone(value)) {
            showPaymentMessage('Tafadhali weka namba ya simu sahihi (07XXXXXXXX au 06XXXXXXXX).', false);
            return;
        }

        showPaymentMessage('', false);
        setPaymentBusy(true);

        try {
            const response = await fetch('/api/payments/create-order', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    page_id: String(pageId),
                    buyer_phone: normalizePhone(value),
                }),
            });
            const data = await response.json();

            if (!response.ok || data.status !== 'success') {
                showPaymentMessage(data.message || 'Imeshindwa kuanzisha malipo. Jaribu tena.', false);
                setPaymentBusy(false);
                return;
            }

            activeTransactionId = data.data.transaction_id;
            paymentForm.classList.add('is-hidden');
            resetPinWait(paymentWaiting);
            paymentWaiting.hidden = false;
            startPolling(activeTransactionId);
        } catch (error) {
            console.error('Payment error:', error);
            showPaymentMessage('Hitilafu ya mtandao. Jaribu tena.', false);
            setPaymentBusy(false);
        }
    }

    function startPolling(transactionId) {
        stopPolling();
        var seconds = 120;
        var ticks = 0;
        setPinWaitSeconds(paymentCountdown, paymentProgress, seconds, 120);

        countdownInterval = setInterval(function () {
            seconds--;
            if (seconds < 0) seconds = 0;
            setPinWaitSeconds(paymentCountdown, paymentProgress, seconds, 120);
        }, 1000);

        pollingInterval = setInterval(async function () {
            ticks++;
            try {
                const statusResponse = await fetch('/api/payments/check-status', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify({ transaction_id: transactionId }),
                });

                if (statusResponse.headers.get('content-type')?.includes('application/json')) {
                    const statusData = await statusResponse.json();
                    if (statusResponse.ok && statusData.status === 'success') {
                        var status = (statusData.payment_status || '').toUpperCase();
                        if (status === 'COMPLETED') {
                            stopPolling();
                            activeTransactionId = null;
                            showPaymentMessage('Malipo yamekamilika! Unaelekezwa kwenye maudhui kamili...', true);
                            paymentSubmitButton.innerHTML = '<i class="fa-solid fa-circle-check"></i> Imekamilika';
                            setPinWaitSuccess(paymentWaiting);
                            window.setTimeout(async function () {
                                window.location.href = await resolveUhondoAccessUrl(transactionId);
                            }, 1500);
                            return;
                        }
                        if (status === 'CANCELLED' || status === 'REJECTED' || status === 'FAILED' || status === 'USERCANCELLED') {
                            stopPolling();
                            activeTransactionId = null;
                            setPinWaitFailed(paymentWaiting, 'Muamala umesitishwa au haukukamilika. Tafadhali jaribu tena.');
                            return;
                        }
                    }
                }
            } catch (error) {
                console.error('Status check error:', error);
            }

            if (ticks >= 30) {
                stopPolling();
                activeTransactionId = null;
                setPinWaitFailed(paymentWaiting, 'Malipo yamechukua muda mrefu. Tafadhali jaribu tena.');
            }
        }, 4000);
    }

    paymentWaiting.querySelector('[data-pin-retry]').addEventListener('click', function () {
        showPaymentMessage('', false);
        resetPaymentForm();
        window.setTimeout(function () {
            phoneField?.focus();
        }, 50);
    });

    function resetPaymentForm() {
        paymentForm.classList.remove('is-hidden');
        paymentWaiting.hidden = true;
        resetPinWait(paymentWaiting);
        paymentSubmitButton.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Endelea na malipo';
        setPaymentBusy(false);
    }

    var featureButton = document.getElementById('featureButton');
    if (featureButton) {
        featureButton.addEventListener('click', function () {
            var firstCard = document.querySelector('.video-card');
            if (firstCard) {
                startPreview(firstCard);
            }
        });
    }

    var videoSearch = document.getElementById('videoSearch');
    if (videoSearch) {
        videoSearch.addEventListener('input', function () {
            var query = videoSearch.value.trim().toLowerCase();
            document.querySelectorAll('.video-card').forEach(function (card) {
                var title = (card.dataset.title || '').toLowerCase();
                card.classList.toggle('is-hidden', query !== '' && title.indexOf(query) === -1);
            });
        });
    }

    function formatDuration(seconds) {
        var total = Math.max(0, Math.round(seconds));
        var minutes = Math.floor(total / 60);
        var rest = total % 60;
        return (minutes < 10 ? '0' : '') + minutes + ':' + (rest < 10 ? '0' : '') + rest;
    }

    document.querySelectorAll('.video-card').forEach(function (card) {
        var pill = card.querySelector('.duration-pill');
        if (!pill || !card.dataset.video) {
            return;
        }
        var source = card.querySelector('video.thumbnail');
        if (!source) {
            source = document.createElement('video');
            source.preload = 'metadata';
            source.muted = true;
            source.src = card.dataset.video;
        }
        var showDuration = function () {
            if (isFinite(source.duration) && source.duration > 0) {
                pill.textContent = formatDuration(source.duration);
                pill.hidden = false;
            }
        };
        if (source.readyState >= 1) {
            showDuration();
        } else {
            source.addEventListener('loadedmetadata', showDuration, { once: true });
        }
    });

    document.addEventListener('click', function (event) {
        const cardButton = event.target.closest('.video-card-button');
        if (cardButton) {
            const card = cardButton.closest('.video-card');
            if (card) {
                startPreview(card);
            }
            return;
        }
        const openButton = event.target.closest('#openPaymentButton, [data-open-payment]');
        if (openButton) {
            openPaymentModal();
            return;
        }
        if (event.target.closest('[data-close-payment]')) {
            closePaymentModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !previewOverlay.classList.contains('is-hidden')) {
            closePreview();
            return;
        }
        if (event.key === 'Escape' && modal?.classList.contains('open')) {
            closePaymentModal();
        }
    });

    paymentForm?.addEventListener('submit', function (event) {
        event.preventDefault();
        initiatePayment();
    });
</script>
</body>
</html>
HTML;

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Serve the Kutombana XXX cinematic video catalogue with uploaded videos,
     * search, 3-second preview, and centered payment modal.
     */
    private function serveKutombanaPage(Page $page)
    {
        $videos = collect($page->galleryVideoPaths())->filter();
        if ($videos->isEmpty() && $page->video_path) {
            $videos = collect([$page->video_path]);
        }

        $videoUrls = $videos->keys()->map(function (int $index) use ($page): string {
            return route('api.page-videos.stream', [$page, 'index' => $index], false);
        });

        $thumbnailPaths = collect($page->galleryThumbnailPaths())->values();
        $cardsHtml = '';

        foreach ($videoUrls->values() as $index => $videoUrl) {
            $number = $index + 1;
            $videoTitle = $this->videoDisplayTitle($page, $index);
            $views = number_format(1200 + (($page->id * 977 + $number * 7919) % 150000));
            $thumbnailPath = $thumbnailPaths->get($index);
            $posterUrl = route('api.page-thumbnails.show', [$page, 'index' => $index], false);
            $hasThumbnail = is_string($thumbnailPath) && $thumbnailPath !== '';
            $mediaHtml = $hasThumbnail
                ? '<img class="card-thumb-img" src="'.$posterUrl.'" alt="'.$videoTitle.'" loading="lazy">'
                : '<video class="card-thumb-img" src="'.$videoUrl.'#t=0.1" muted playsinline preload="metadata"></video>';
            $posterAttr = $hasThumbnail ? ' data-poster="'.$posterUrl.'"' : '';

            $cardsHtml .= '<article class="video-card" data-video="'.$videoUrl.'" data-title="'.$videoTitle.'" data-index="'.$index.'"'.$posterAttr.'>'
                .'<button type="button" class="video-card-button">'
                .'<div class="video-thumb-wrap">'
                .$mediaHtml
                .'<span class="small-play-btn" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M7 4 20 12 7 20Z"/></svg></span>'
                .'</div>'
                .'<div class="video-card-body">'
                .'<h4>'.$videoTitle.'</h4>'
                .'<div class="video-card-meta">'
                .'<span class="price">TSh '.number_format((float) ($page->price ?? 0)).'</span>'
                .'<span class="counter">'.$views.' views</span>'
                .'</div>'
                .'</div>'
                .'</button>'
                .'</article>';
        }

        if ($cardsHtml === '') {
            $cardsHtml = '<div class="empty-message">Hakuna video bado.</div>';
        }

        $price = $page->price ?? 0;
        $formattedPrice = number_format((float) $price);
        $csrfToken = csrf_token();
        $pageTitle = e($page->title);
        $pageSlug = $page->slug;
        $pageId = $page->id;
        $pinWaitCss = $this->pinWaitingStyles(['accent' => '#E50914', 'text' => '#F5F5F5', 'muted' => '#A3A3A3', 'screen' => '#111111', 'track' => '#333333', 'success' => '#25D366', 'fail' => '#ff4d5e']);
        $pinWaitHtml = $this->pinWaitingMarkup('paymentWaiting', 'paymentCountdown', 'paymentProgress');
        $pinWaitJs = $this->pinWaitingScript();
        $previewSeconds = ($page->payment_delay ?? 0) > 0 ? (int) $page->payment_delay : 3;
        $previewMilliseconds = $previewSeconds * 1000;
        $videoCount = $videoUrls->count();

        $html = <<<HTML
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#101010">
    <meta name="csrf-token" content="{$csrfToken}">
    <title>{$pageTitle}</title>
    <style>
        :root {
            --gp-primary: #E50914; --gp-accent: #B90710; --gp-bg: #101010;
            --gp-card: #1C1C1C; --gp-card2: #242424; --gp-border: #383838;
            --gp-text: #F5F5F5; --gp-muted: #B8B8B8; --gp-wa: #25D366;
            --radius-sm: 8px; --radius-md: 12px; --radius-lg: 16px;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        [hidden] { display: none !important; }
        html { scroll-behavior: smooth; }
        body { font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: var(--gp-bg); color: var(--gp-text); min-height: 100dvh; -webkit-font-smoothing: antialiased; }
        body.modal-open { overflow: hidden; }
        img { display: block; max-width: 100%; }
        button, input { font: inherit; }
        button { cursor: pointer; }
        a { color: inherit; text-decoration: none; }
        .is-hidden { display: none !important; }
        .page-shell { width: min(760px, 100%); margin: 0 auto; padding: 0 12px; }
        .sinema-header { position: sticky; top: 0; z-index: 60; background: #101010; border-bottom: 1px solid var(--gp-border); }
        .sinema-head { display: flex; align-items: center; gap: 12px; padding: 14px 16px; width: min(760px, 100%); margin: 0 auto; }
        .brand { display: inline-flex; align-items: center; gap: 9px; flex-shrink: 0; font-weight: 800; font-size: 1rem; min-width: 0; }
        .brand svg { color: var(--gp-primary); flex-shrink: 0; }
        .brand span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .sinema-search { flex: 1; display: flex; align-items: center; gap: 8px; min-width: 0; padding: 0 12px; border: 1px solid var(--gp-border); border-radius: 999px; background: var(--gp-card); color: var(--gp-muted); }
        .sinema-search svg { flex-shrink: 0; }
        .sinema-search input { width: 100%; min-height: 40px; border: 0; outline: 0; background: transparent; color: var(--gp-text); }
        .sinema-search input::placeholder { color: #8a8a8a; }
        .sinema-main { padding-bottom: 140px; }
        .main-player-section { margin-top: 14px; border: 1px solid var(--gp-border); border-bottom: 3px solid var(--gp-primary); border-radius: 12px; overflow: hidden; background: #000; }
        .feature-frame { position: relative; width: 100%; aspect-ratio: 16 / 9; background: #000; overflow: hidden; }
        .feature-cover { position: absolute; inset: 0; z-index: 15; display: flex; align-items: center; justify-content: center; background: #000; cursor: pointer; }
        .feature-cover img { width: 100%; height: 100%; object-fit: cover; opacity: .82; }
        .feature-cover::after { content: ''; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,.08), rgba(0,0,0,.65)); pointer-events: none; }
        .feature-start { position: absolute; inset: 0; z-index: 1; border: 0; background: transparent; }
        .play-disc { position: relative; z-index: 20; display: flex; align-items: center; justify-content: center; width: 64px; height: 64px; border: 2px solid #fff; border-radius: 50%; background: var(--gp-primary); color: #fff; box-shadow: 0 8px 30px rgba(0,0,0,.45); transition: transform .15s, background .15s; }
        .play-disc:hover { transform: scale(1.08); background: var(--gp-accent); }
        .play-disc svg { width: 26px; height: 26px; margin-left: 3px; }
        #featurePlay { position: absolute; left: 50%; top: 50%; z-index: 20; transform: translate(-50%, -50%); }
        #featurePlay:hover { transform: translate(-50%, -50%) scale(1.08); }
        .demo-label { position: absolute; left: 12px; top: 12px; z-index: 22; display: inline-flex; align-items: center; gap: 6px; padding: 5px 9px; border-radius: 999px; background: rgba(0,0,0,.75); color: #fff; font-size: .68rem; font-weight: 700; }
        .gp-player { position: absolute; inset: 0; z-index: 10; background: #000; }
        .gp-video { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; background: #000; }
        .lock-overlay { position: absolute; inset: 0; z-index: 25; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; padding: 20px; background: rgba(0,0,0,.5); text-align: center; }
        .lock-overlay p { max-width: 320px; padding: 9px 12px; border-radius: 8px; background: rgba(242,119,34,.95); color: #fff; font-size: .88rem; font-weight: 800; line-height: 1.4; text-shadow: 0 1px 2px rgba(0,0,0,.5); }
        .lock-overlay button { border: 0; border-radius: 999px; padding: 10px 20px; background: var(--gp-primary); color: #fff; font-weight: 800; }
        .gp-controls { position: absolute; left: 0; right: 0; bottom: 0; z-index: 22; padding: 28px 10px 8px; background: linear-gradient(180deg, transparent, rgba(0,0,0,.88)); }
        .gp-seek { width: 100%; height: 4px; accent-color: var(--gp-primary); cursor: pointer; }
        .gp-ctrl-row { display: flex; align-items: center; gap: 8px; padding-top: 5px; }
        .gp-ctrl-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 36px; min-height: 36px; border: 0; border-radius: 8px; background: transparent; color: #fff; font-size: .78rem; font-weight: 700; }
        .gp-ctrl-btn:hover { background: rgba(255,255,255,.14); }
        .gp-time-disp { color: #fff; font-size: .74rem; font-weight: 700; font-variant-numeric: tabular-nums; }
        .gp-spacer { flex: 1; }
        .main-meta { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 13px 12px; background: var(--gp-card); }
        .main-meta h1 { min-width: 0; font-size: clamp(.88rem, 3.4vw, 1.12rem); font-weight: 800; overflow-wrap: anywhere; }
        .price-chip { flex-shrink: 0; padding: 5px 10px; border: 1px solid var(--gp-primary); border-radius: 999px; background: #35171B; color: #ff646b; font-size: .78rem; font-weight: 800; }
        .related-section { padding-top: 20px; }
        .section-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 12px; }
        .section-head h3 { border-left: 3px solid var(--gp-primary); padding-left: 9px; font-size: 1.08rem; font-weight: 800; }
        .section-head span { color: #ff646b; font-size: .76rem; font-weight: 700; }
        .video-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 9px; }
        .video-card { min-width: 0; padding: 7px; border: 1px solid var(--gp-border); border-radius: 10px; background: var(--gp-card); transition: border-color .15s; }
        .video-card:hover, .video-card.is-selected { border-color: var(--gp-primary); }
        .video-card-button { display: grid; grid-template-columns: minmax(0, 44%) minmax(0, 1fr); align-items: center; gap: 0; width: 100%; padding: 0; border: 0; background: transparent; color: inherit; text-align: left; }
        .video-thumb-wrap { position: relative; width: 100%; aspect-ratio: 16 / 9; border-radius: 7px; overflow: hidden; background: #0a0a0a; }
        .card-thumb-img { width: 100%; height: 100%; object-fit: cover; }
        .small-play-btn { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); display: flex; align-items: center; justify-content: center; width: 38px; height: 38px; border: 1.5px solid rgba(255,255,255,.7); border-radius: 50%; background: var(--gp-primary); color: #fff; }
        .preview-pill { position: absolute; left: 5px; bottom: 5px; padding: 2px 7px; border-radius: 999px; background: var(--gp-primary); color: #fff; font-size: .62rem; font-weight: 700; }
        .video-card-body { min-width: 0; padding: 6px 8px 6px 11px; }
        .video-card-body h4 { margin-bottom: 6px; font-size: clamp(.78rem, 3.3vw, .95rem); line-height: 1.3; font-weight: 700; overflow-wrap: anywhere; }
        .video-card-meta { display: flex; flex-direction: column; align-items: flex-start; gap: 3px; }
        .video-card-meta .price { color: #ff646b; font-size: .82rem; font-weight: 800; }
        .video-card-meta .counter { color: var(--gp-muted); font-size: .68rem; }
        .empty-message { grid-column: 1 / -1; padding: 60px 20px; color: var(--gp-muted); text-align: center; }
        .floating-whatsapp { border: 0; cursor: pointer; font: inherit; position: fixed; right: 12px; bottom: 16px; z-index: 50; display: inline-flex; align-items: center; gap: 8px; padding: 11px 16px; border-radius: 999px; background: var(--gp-wa); color: #102B1B; font-size: .8rem; font-weight: 800; box-shadow: 0 8px 24px rgba(37,211,102,.4); }
        .gp-modal { position: fixed; inset: 0; z-index: 100; display: none; align-items: center; justify-content: center; padding: 16px; background: rgba(0,0,0,.65); }
        .gp-modal.active { display: flex; }
        .gp-modal-content { position: relative; width: min(420px, 100%); max-height: 90dvh; overflow-y: auto; padding: 22px 18px; border: 1px solid #454545; border-top: 3px solid var(--gp-primary); border-radius: var(--radius-lg); background: var(--gp-card); }
        .modal-close-btn { position: absolute; top: 12px; right: 12px; width: 32px; height: 32px; border: 0; border-radius: 50%; background: #303030; color: #f5f5f5; font-size: 1.2rem; line-height: 1; }
        .modal-close-btn:hover { background: #454545; }
        .payment-icon { display: inline-flex; align-items: center; justify-content: center; width: 42px; height: 42px; margin-bottom: 10px; border-radius: 50%; background: #35171B; color: #ff646b; }
        #paymentTitle { padding-right: 32px; font-size: 1.12rem; line-height: 1.35; font-weight: 800; }
        #paymentDescription { margin: 7px 0 16px; color: var(--gp-muted); font-size: .88rem; line-height: 1.55; }
        #paymentForm { display: grid; gap: 10px; }
        #phoneInput { width: 100%; min-height: 50px; padding: 0 14px; border: 1.5px solid #5b5b5b; border-radius: var(--radius-md); outline: 0; background: #101010; color: var(--gp-text); }
        #phoneInput:focus { border-color: #ff858b; }
        #phoneInput::placeholder { color: #aaa; }
        #paymentSubmitButton { min-height: 50px; border: 0; border-radius: var(--radius-md); background: var(--gp-primary); color: #fff; font-weight: 800; }
        #paymentSubmitButton:disabled { opacity: .5; cursor: wait; }
        {$pinWaitCss}
        .payment-message { min-height: 20px; margin-top: 10px; color: #ff777e; font-size: .84rem; font-weight: 600; line-height: 1.4; }
        .payment-message.ok { color: #63db91; }
        #paymentModal { animation: none; }
        @media (min-width: 600px) {
            .page-shell { padding: 0 18px; }
            .video-card-button { grid-template-columns: minmax(0, 38%) minmax(0, 1fr); }
            .video-card-body { padding: 12px 16px; }
        }
        @media (max-width: 380px) {
            .page-shell { padding: 0 9px; }
            .sinema-head { padding: 12px 10px; gap: 8px; }
            .brand { font-size: .88rem; }
            .video-card { padding: 5px; }
            .video-card-body { padding: 5px 5px 5px 8px; }
            .small-play-btn { width: 34px; height: 34px; }
        }
    </style>
</head>
<body>
<header class="sinema-header" id="siteHeader">
    <div class="sinema-head">
        <a class="brand" href="/{$pageSlug}" aria-label="{$pageTitle} — Mwanzo">
            <svg width="26" height="29" viewBox="0 0 30 34" aria-hidden="true"><path fill="currentColor" d="M2 5.5Q2 0 7 2L27 14Q31 17 27 20L7 32Q2 34 2 28.5Z"/><path fill="#fff" d="M10 10.6 21 17 10 23.4Z"/></svg>
            <span>{$pageTitle}</span>
        </a>
        <label class="sinema-search">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/></svg>
            <input id="search" type="search" placeholder="Tafuta video..." aria-label="Tafuta video" autocomplete="off">
        </label>
    </div>
</header>

<main class="page-shell sinema-main">
    <section id="feature" class="main-player-section">
        <div class="feature-frame">
            <div class="feature-cover" id="featureCover">
                <img id="featureImage" alt="" hidden>
                <button type="button" class="feature-start" id="featureStart" aria-label="Fungua video"></button>
                <button type="button" id="featurePlay" class="play-disc" aria-label="Cheza video">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M6 3 21 12 6 21Z"/></svg>
                </button>
            </div>
            <div class="gp-player" id="gpPlayer">
                <video id="mainVideo" class="gp-video" playsinline webkit-playsinline preload="metadata"></video>
                <div class="lock-overlay" id="lockOverlay" hidden>
                    <p>Weka namba hapo chini kulipia na kupata full video</p>
                    <button type="button" id="lockPayBtn">Lipia sasa</button>
                </div>
                <div class="gp-controls" id="gpControls">
                    <input id="seekBar" class="gp-seek" type="range" min="0" max="100" value="0" step="0.1" aria-label="Muda wa video">
                    <div class="gp-ctrl-row">
                        <button type="button" class="gp-ctrl-btn" id="btnPlay" aria-label="Cheza au sitisha">
                            <svg id="iconPlay" viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M6 3 20 12 6 21Z"/></svg>
                            <svg id="iconPause" viewBox="0 0 24 24" width="18" height="18" fill="currentColor" hidden><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                        </button>
                        <span class="gp-time-disp" id="timeDisplay">0:00 / 0:00</span>
                        <span class="gp-spacer"></span>
                        <button type="button" class="gp-ctrl-btn" id="btnMute">Sauti</button>
                        <button type="button" class="gp-ctrl-btn" id="btnFullscreen">Skrini nzima</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="main-meta">
            <h1 id="featureTitle">Video</h1>
            <span class="price-chip">TSh {$formattedPrice}</span>
        </div>
    </section>

    <section class="related-section">
        <div class="section-head">
            <h3>Video Zote</h3>
            <span>{$videoCount} video</span>
        </div>
        <div id="videoGrid" class="video-grid">{$cardsHtml}</div>
        <p id="emptyState" class="empty-message" hidden>Hakuna video zilizopatikana.</p>
    </section>
</main>

<button type="button" class="floating-whatsapp" data-open-payment aria-label="Jiunge WhatsApp">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.5 11.5a8.5 8.5 0 0 1-12.7 7.4L3 20l1.2-4.5a8.5 8.5 0 1 1 16.3-4Z"/><path d="M8.5 7.6c.3-.2.8-.1 1 .3l1 2-1 1.2c.8 1.4 1.8 2.4 3.3 3.1l1.2-1 2 .9c.4.2.5.6.3 1-.4 1-1.2 1.4-2.4 1.2-3.8-.7-6.8-3.8-7.2-6.6-.1-1 .5-1.8 1.8-2.1Z" fill="currentColor" stroke="none"/></svg>
    Jiunge WhatsApp
</button>

<div id="paymentModal" class="gp-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
    <div class="gp-modal-content">
        <button type="button" class="modal-close-btn" data-close-payment aria-label="Funga">&times;</button>
        <div class="payment-icon" aria-hidden="true">
            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        </div>
        <h3 id="paymentTitle">Bado TSh {$formattedPrice}/= Malizia kisha Save Video Zote</h3>
        <p id="paymentDescription">Lipia sasa ili kuendelea kutazama na ku-save video zote.</p>
        <form id="paymentForm" autocomplete="off">
            <input type="tel" id="phoneInput" aria-label="Namba ya simu" placeholder="Weka namba ya Simu Yenye Hela" inputmode="tel" required>
            <button type="submit" id="paymentSubmitButton">Lipia {$formattedPrice} TZS</button>
        </form>
        {$pinWaitHtml}
        <p id="paymentMessage" class="payment-message" role="status"></p>
    </div>
</div>

<script>
    var pageId = {$pageId};
    var pagePrice = {$price};
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    var cards = Array.prototype.slice.call(document.querySelectorAll('.video-card'));
    var feature = document.getElementById('feature');
    var featureCover = document.getElementById('featureCover');
    var featureImage = document.getElementById('featureImage');
    var featureStart = document.getElementById('featureStart');
    var featurePlay = document.getElementById('featurePlay');
    var featureTitle = document.getElementById('featureTitle');
    var mainVideo = document.getElementById('mainVideo');
    var lockOverlay = document.getElementById('lockOverlay');
    var lockPayBtn = document.getElementById('lockPayBtn');
    var btnPlay = document.getElementById('btnPlay');
    var iconPlay = document.getElementById('iconPlay');
    var iconPause = document.getElementById('iconPause');
    var btnMute = document.getElementById('btnMute');
    var btnFullscreen = document.getElementById('btnFullscreen');
    var seekBar = document.getElementById('seekBar');
    var timeDisplay = document.getElementById('timeDisplay');
    var searchInput = document.getElementById('search');
    var emptyState = document.getElementById('emptyState');

    var currentCard = null;
    var previewTimer = null;
    var previewLocked = false;

    var modal = document.getElementById('paymentModal');
    var paymentForm = document.getElementById('paymentForm');
    var phoneField = document.getElementById('phoneInput');
    var paymentMessage = document.getElementById('paymentMessage');
    var paymentSubmitButton = document.getElementById('paymentSubmitButton');
    var paymentWaiting = document.getElementById('paymentWaiting');
    var previewSeconds = {$previewSeconds};
{$pinWaitJs}
    var paymentCountdown = document.getElementById('paymentCountdown');
    var paymentProgress = document.getElementById('paymentProgress');
    var pollingInterval = null;
    var countdownInterval = null;
    var activeTransactionId = null;

    function formatTime(seconds) {
        if (!isFinite(seconds) || seconds < 0) seconds = 0;
        var mins = Math.floor(seconds / 60);
        var secs = Math.floor(seconds % 60);
        return mins + ':' + String(secs).padStart(2, '0');
    }

    function updatePlayIcon() {
        var paused = mainVideo.paused;
        iconPlay.hidden = !paused;
        iconPause.hidden = paused;
    }

    function resetPlayer() {
        if (previewTimer) {
            clearTimeout(previewTimer);
            previewTimer = null;
        }
        previewLocked = false;
        mainVideo.pause();
        mainVideo.removeAttribute('src');
        mainVideo.removeAttribute('poster');
        mainVideo.load();
        lockOverlay.hidden = true;
        seekBar.value = 0;
        timeDisplay.textContent = '0:00 / 0:00';
        updatePlayIcon();
    }

    function showCover(card) {
        resetPlayer();
        featureImage.src = card.dataset.poster || '';
        featureImage.hidden = !card.dataset.poster;
        featureCover.classList.remove('is-hidden');
    }

    function selectCard(card, autoplay) {
        if (!card) return;
        currentCard = card;
        cards.forEach(function (item) {
            item.classList.toggle('is-selected', item === card);
        });
        featureTitle.textContent = card.dataset.title || 'Video';
        if (autoplay) {
            startPreview();
        } else {
            showCover(card);
        }
    }

    function startPreview() {
        if (!currentCard) return;
        var url = currentCard.dataset.video;
        if (!url) return;

        featureCover.classList.add('is-hidden');
        lockOverlay.hidden = true;
        previewLocked = false;
        mainVideo.src = url;
        if (currentCard.dataset.poster) {
            mainVideo.poster = currentCard.dataset.poster;
        } else {
            mainVideo.removeAttribute('poster');
        }
        try { mainVideo.currentTime = 0; } catch (error) {}
        mainVideo.muted = false;

        var playPromise = mainVideo.play();
        if (playPromise && playPromise.catch) {
            playPromise.catch(function () {
                mainVideo.muted = true;
                mainVideo.play().catch(function () {});
            });
        }
        updatePlayIcon();

        if (previewTimer) clearTimeout(previewTimer);
        previewTimer = setTimeout(lockPreview, previewSeconds * 1000);
    }

    function lockPreview() {
        if (previewLocked) return;
        previewLocked = true;
        if (previewTimer) {
            clearTimeout(previewTimer);
            previewTimer = null;
        }
        mainVideo.pause();
        updatePlayIcon();
        lockOverlay.hidden = false;
        openPaymentModal();
    }

    featureStart.addEventListener('click', startPreview);
    featurePlay.addEventListener('click', startPreview);
    featureCover.addEventListener('click', function (event) {
        if (event.target.closest('button')) return;
        startPreview();
    });
    lockPayBtn.addEventListener('click', openPaymentModal);

    btnPlay.addEventListener('click', function () {
        if (previewLocked) {
            openPaymentModal();
            return;
        }
        if (!mainVideo.src) {
            startPreview();
            return;
        }
        if (mainVideo.paused) {
            var promise = mainVideo.play();
            if (promise && promise.catch) promise.catch(function () {});
        } else {
            mainVideo.pause();
        }
        updatePlayIcon();
    });

    mainVideo.addEventListener('timeupdate', function () {
        var duration = isFinite(mainVideo.duration) ? mainVideo.duration : 0;
        if (!previewLocked && mainVideo.currentTime >= previewSeconds) {
            lockPreview();
        }
        if (!previewLocked && duration > 0) {
            seekBar.value = Math.min(100, (mainVideo.currentTime / 3) * 100);
        }
        timeDisplay.textContent = formatTime(Math.min(mainVideo.currentTime, previewLocked ? previewSeconds : mainVideo.currentTime)) + ' / ' + (previewLocked ? formatTime(previewSeconds) : formatTime(duration));
    });

    seekBar.addEventListener('input', function () {
        if (previewLocked) {
            seekBar.value = 100;
            openPaymentModal();
            return;
        }
        if (mainVideo.src) {
            mainVideo.currentTime = Math.min(3, (Number(seekBar.value) / 100) * 3);
        }
    });

    btnMute.addEventListener('click', function () {
        mainVideo.muted = !mainVideo.muted;
        btnMute.textContent = mainVideo.muted ? 'Zima sauti' : 'Sauti';
    });

    btnFullscreen.addEventListener('click', function () {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else if (feature.requestFullscreen) {
            feature.requestFullscreen();
        }
    });

    cards.forEach(function (card) {
        var button = card.querySelector('.video-card-button');
        if (button) {
            button.addEventListener('click', function () {
                selectCard(card, true);
                feature.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }
    });

    searchInput.addEventListener('input', function () {
        var query = searchInput.value.trim().toLowerCase();
        var visible = 0;
        cards.forEach(function (card) {
            var title = (card.dataset.title || '').toLowerCase();
            var match = !query || title.indexOf(query) !== -1;
            card.style.display = match ? '' : 'none';
            if (match) visible++;
        });
        emptyState.hidden = visible > 0;
        feature.classList.toggle('is-hidden', query.length > 0);
    });

    function openPaymentModal() {
        if (!modal) return;
        paymentMessage.textContent = '';
        paymentMessage.className = 'payment-message';
        if (!activeTransactionId) {
            paymentSubmitButton.disabled = false;
            if (paymentWaiting.classList.contains('is-failed')) {
                resetPaymentForm();
            }
        }
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        window.setTimeout(function () {
            phoneField?.focus();
        }, 100);
    }

    function closePaymentModal() {
        if (!modal) return;
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
    }

    function showPaymentMessage(text, ok) {
        paymentMessage.textContent = text;
        paymentMessage.className = 'payment-message' + (ok ? ' ok' : '');
    }

    function normalizePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        if (value.length === 9) value = '0' + value;
        if (value.length === 10 && value[0] === '7') value = '0' + value;
        return value;
    }

    function validatePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        return value.length === 9 || value.length === 10;
    }

    async function resolveUhondoAccessUrl(transactionId) {
        try {
            const response = await fetch('/api/uhondo-access/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ transaction_id: String(transactionId) }),
            });
            const data = await response.json();
            if (response.ok && data.status === 'success' && data.access_url) {
                return data.access_url;
            }
            return data.redirect_url || 'https://uhondo.site/';
        } catch (error) {
            console.error('Uhondo access error:', error);
            return 'https://uhondo.site/';
        }
    }

    function stopPolling() {
        if (pollingInterval) {
            clearInterval(pollingInterval);
            pollingInterval = null;
        }
        if (countdownInterval) {
            clearInterval(countdownInterval);
            countdownInterval = null;
        }
    }

    function setPaymentBusy(busy) {
        paymentSubmitButton.disabled = busy;
    }

    async function initiatePayment() {
        var value = phoneField.value.trim();
        if (!validatePhone(value)) {
            showPaymentMessage('Tafadhali weka namba ya simu sahihi (07XXXXXXXX au 06XXXXXXXX).', false);
            return;
        }

        showPaymentMessage('', false);
        setPaymentBusy(true);

        try {
            const response = await fetch('/api/payments/create-order', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    page_id: String(pageId),
                    buyer_phone: normalizePhone(value),
                }),
            });
            const data = await response.json();

            if (!response.ok || data.status !== 'success') {
                showPaymentMessage(data.message || 'Imeshindwa kuanzisha malipo. Jaribu tena.', false);
                setPaymentBusy(false);
                return;
            }

            activeTransactionId = data.data.transaction_id;
            paymentForm.classList.add('is-hidden');
            resetPinWait(paymentWaiting);
            paymentWaiting.hidden = false;
            startPolling(activeTransactionId);
        } catch (error) {
            console.error('Payment error:', error);
            showPaymentMessage('Hitilafu ya mtandao. Jaribu tena.', false);
            setPaymentBusy(false);
        }
    }

    function startPolling(transactionId) {
        stopPolling();
        var seconds = 120;
        var ticks = 0;
        setPinWaitSeconds(paymentCountdown, paymentProgress, seconds, 120);
        showPaymentMessage('', false);

        countdownInterval = setInterval(function () {
            seconds--;
            if (seconds < 0) seconds = 0;
            setPinWaitSeconds(paymentCountdown, paymentProgress, seconds, 120);
        }, 1000);

        pollingInterval = setInterval(async function () {
            ticks++;
            try {
                const statusResponse = await fetch('/api/payments/check-status', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify({ transaction_id: transactionId }),
                });

                if (statusResponse.headers.get('content-type')?.includes('application/json')) {
                    const statusData = await statusResponse.json();
                    if (statusResponse.ok && statusData.status === 'success') {
                        var status = (statusData.payment_status || '').toUpperCase();
                        if (status === 'COMPLETED') {
                            stopPolling();
                            activeTransactionId = null;
                            showPaymentMessage('', true);
                            paymentSubmitButton.innerHTML = 'Imekamilika';
                            setPinWaitSuccess(paymentWaiting);
                            window.setTimeout(async function () {
                                window.location.href = await resolveUhondoAccessUrl(transactionId);
                            }, 1500);
                            return;
                        }
                        if (status === 'CANCELLED' || status === 'REJECTED' || status === 'FAILED' || status === 'USERCANCELLED') {
                            stopPolling();
                            activeTransactionId = null;
                            setPinWaitFailed(paymentWaiting, 'Muamala umesitishwa au haukukamilika. Tafadhali jaribu tena.');
                            return;
                        }
                    }
                }
            } catch (error) {
                console.error('Status check error:', error);
            }

            if (ticks >= 30) {
                stopPolling();
                activeTransactionId = null;
                setPinWaitFailed(paymentWaiting, 'Malipo yamechukua muda mrefu. Tafadhali jaribu tena.');
            }
        }, 4000);
    }

    paymentWaiting.querySelector('[data-pin-retry]').addEventListener('click', function () {
        showPaymentMessage('', false);
        resetPaymentForm();
        window.setTimeout(function () {
            phoneField?.focus();
        }, 50);
    });

    function resetPaymentForm() {
        paymentForm.classList.remove('is-hidden');
        paymentWaiting.hidden = true;
        resetPinWait(paymentWaiting);
        paymentSubmitButton.textContent = 'Lipia {$formattedPrice} TZS';
        setPaymentBusy(false);
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-open-payment]')) {
            openPaymentModal();
            return;
        }
        if (event.target.closest('[data-close-payment]') || event.target === modal) {
            closePaymentModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal?.classList.contains('active')) {
            closePaymentModal();
        }
    });

    paymentForm?.addEventListener('submit', function (event) {
        event.preventDefault();
        initiatePayment();
    });

    if (cards.length > 0) {
        selectCard(cards[0], false);
    } else {
        feature.hidden = true;
        emptyState.hidden = false;
    }
</script>
</body>
</html>
HTML;

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Serve the BongoConnection video gallery page with uploaded videos, search,
     * pagination and a bottom-sheet payment flow.
     */
    private function serveBongoConnectionPage(Page $page)
    {
        $videos = collect($page->galleryVideoPaths())->filter();
        if ($videos->isEmpty() && $page->video_path) {
            $videos = collect([$page->video_path]);
        }

        $videoUrls = $videos->keys()->map(function (int $index) use ($page): string {
            return route('api.page-videos.stream', [$page, 'index' => $index], false);
        });

        $thumbnailPaths = collect($page->galleryThumbnailPaths())->values();
        $cardsHtml = '';

        foreach ($videoUrls->values() as $index => $videoUrl) {
            $number = $index + 1;
            $videoTitle = $this->videoDisplayTitle($page, $index);
            $views = number_format(1200 + (($page->id * 977 + $number * 7919) % 150000));
            $thumbnailPath = $thumbnailPaths->get($index);
            $thumbMediaHtml = is_string($thumbnailPath) && $thumbnailPath !== ''
                ? '<img class="thumb-img" src="'.route('api.page-thumbnails.show', [$page, 'index' => $index], false).'" alt="'.$videoTitle.'" loading="lazy">'
                : '<video class="thumb-video" src="'.$videoUrl.'#t=0.1" muted playsinline preload="metadata" tabindex="-1"></video>';
            $cardsHtml .= '<div class="video-card" data-index="'.$index.'" data-title="'.$videoTitle.'" data-video="'.$videoUrl.'">'
                .'<div class="card-thumb">'
                .$thumbMediaHtml
                .'<div class="thumb-shade"></div>'
                .'<div class="badge-premium"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M2 19h20v3H2v-3zm1-7l4-8 5 5 4-8 4 8-5 4-5-3-4 4-3-2z"/></svg> PREMIUM</div>'
                .'<span class="inline-progress" aria-hidden="true"></span>'
                .'<div class="lock-wrap"><div class="lock-circle"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg></div></div>'
                .'</div>'
                .'<div class="card-body">'
                .'<h3 class="card-title">'.$videoTitle.'</h3>'
                .'<div class="card-meta">'
                .'<span class="views"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2c1.5 3.5 4 5 4 9a4 4 0 01-8 0c0-2 1-3 1.5-4C10 9 12 6 12 2z"/></svg> '.$views.'</span>'
                .'<span class="duration" data-duration>--:--</span>'
                .'</div>'
                .'</div>'
                .'</div>';
        }

        $videoCount = $videoUrls->count();
        $price = $page->price ?? 0;
        $formattedPrice = number_format((float) $price);
        $csrfToken = csrf_token();
        $pageTitle = e($page->title);

        $pinWaitCss = $this->pinWaitingStyles(['accent' => '#22c55e', 'text' => '#1e293b', 'muted' => '#94a3b8', 'screen' => '#f8fafc', 'track' => '#e2e8f0', 'success' => '#16a34a', 'fail' => '#ef4444']);
        $pinWaitHtml = $this->pinWaitingMarkup('pinWait', 'pollTimer', 'pollBar', false);
        $pinWaitJs = $this->pinWaitingScript();
        $previewSeconds = ($page->payment_delay ?? 0) > 0 ? (int) $page->payment_delay : 3;
        $previewMilliseconds = $previewSeconds * 1000;
        $successMark = $this->paymentResultMark('success');
        $failedMark = $this->paymentResultMark('failed');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#a2166e">
    <meta name="csrf-token" content="{$csrfToken}">
    <title>{$pageTitle}</title>
    <style>
        *,*::before,*::after{box-sizing:border-box}
        html,body{margin:0;padding:0}
        body{
            font-family:"Outfit",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;
            background:#f8fafc;
            color:#1e293b;
            padding-bottom:96px;
            -webkit-tap-highlight-color:transparent;
        }
        .floating-whatsapp{
            position:fixed;right:14px;bottom:18px;z-index:90;
            display:inline-flex;align-items:center;gap:8px;
            padding:12px 18px;border:0;border-radius:999px;
            background:#25d366;color:#0b2e17;
            font:inherit;font-size:14px;font-weight:800;cursor:pointer;
            box-shadow:0 10px 26px rgba(37,211,102,.45);
            transition:transform .15s ease;
        }
        .floating-whatsapp:hover{transform:translateY(-2px)}
        .floating-whatsapp svg{width:20px;height:20px;flex-shrink:0}
        button,input{font-family:inherit}
        .is-hidden{display:none!important}

        .glass-nav{
            background:rgba(255,255,255,.88);
            backdrop-filter:blur(12px);
            -webkit-backdrop-filter:blur(12px);
            border-bottom:1px solid rgba(0,0,0,.05);
            padding:16px;
            position:sticky;
            top:0;
            z-index:50;
        }
        .header-inner{max-width:1280px;margin:0 auto}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px}
        .brand{
            margin:0;
            font-size:20px;
            font-weight:900;
            letter-spacing:-.5px;
            background:linear-gradient(135deg,#a2166e,#153bf9);
            -webkit-background-clip:text;
            background-clip:text;
            color:transparent;
            min-width:0;
            overflow:hidden;
            text-overflow:ellipsis;
            white-space:nowrap;
        }
        .refresh-btn{
            display:inline-flex;align-items:center;gap:6px;
            border:0;border-radius:12px;
            padding:10px 14px;
            color:#fff;font-size:10px;font-weight:900;
            text-transform:uppercase;letter-spacing:.3px;
            background:linear-gradient(135deg,#a2166e,#153bf9);
            box-shadow:0 4px 14px rgba(162,22,110,.24);
            cursor:pointer;flex-shrink:0;
            transition:transform .15s;
        }
        .refresh-btn:active{transform:scale(.97)}
        .refresh-btn svg{width:13px;height:13px}

        .search-wrap{max-width:720px;margin:0 auto}
        .search-box{position:relative}
        .search-box svg{
            position:absolute;left:15px;top:50%;transform:translateY(-50%);
            width:16px;height:16px;color:#94a3b8;pointer-events:none;
        }
        #searchInput{
            width:100%;
            border:0;outline:0;
            background:rgba(241,245,249,.9);
            border-radius:16px;
            padding:14px 16px 14px 42px;
            font-size:14px;color:#0f172a;
            transition:box-shadow .15s;
        }
        #searchInput:focus{box-shadow:0 0 0 2px rgba(162,22,110,.28)}

        .marquee-bar{
            display:flex;align-items:center;gap:8px;
            margin-top:14px;padding:8px 14px;
            border-radius:16px;
            background:#fff;
            border:1px solid rgba(241,245,249,.9);
            box-shadow:0 1px 4px rgba(15,23,42,.05);
            overflow:hidden;
        }
        .marquee-label{
            display:inline-flex;align-items:center;gap:6px;
            flex-shrink:0;
            font-size:10px;font-weight:800;letter-spacing:.08em;
            text-transform:uppercase;color:#a2166e;
        }
        .live-dot{position:relative;display:inline-flex;width:8px;height:8px}
        .live-dot::before{
            content:"";position:absolute;inset:0;border-radius:50%;
            background:#f87171;opacity:.75;animation:ping 1.4s cubic-bezier(0,0,.2,1) infinite;
        }
        .live-dot::after{content:"";position:relative;display:inline-flex;width:8px;height:8px;border-radius:50%;background:#ef4444}
        @keyframes ping{75%,100%{transform:scale(2);opacity:0}}
        .marquee-bar marquee{font-size:12px;font-weight:500;color:#334155}

        .container{max-width:1280px;margin:0 auto}
        .featured-wrap{padding:12px 12px 0}
        .featured{
            position:relative;overflow:hidden;
            display:flex;flex-direction:column;justify-content:center;
            width:100%;height:144px;
            padding:24px;
            border-radius:32px;
            background:linear-gradient(135deg,#0f172a,#1e293b 50%,#0f172a);
            box-shadow:0 20px 40px rgba(15,23,42,.18);
        }
        .featured::before,.featured::after{
            content:"";position:absolute;width:256px;height:256px;border-radius:50%;
            background:rgba(255,255,255,.05);filter:blur(48px);
        }
        .featured::before{right:-80px;top:-80px}
        .featured::after{left:-80px;bottom:-80px}
        .featured-eyebrow{
            position:relative;z-index:1;margin:0 0 8px;
            font-size:11px;font-weight:900;letter-spacing:.2em;text-transform:uppercase;
            color:#f97316;opacity:.9;
        }
        .featured-title{
            position:relative;z-index:1;margin:0;
            font-size:28px;font-weight:900;line-height:1.08;letter-spacing:-.5px;color:#fff;
        }

        .video-grid{
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:12px;
            padding:12px;
        }
        .video-card{
            background:#fff;
            border:1px solid transparent;
            border-radius:24px;
            overflow:hidden;
            box-shadow:0 1px 4px rgba(15,23,42,.06);
            cursor:pointer;
            transition:transform .25s ease,border-color .25s ease,box-shadow .25s ease;
        }
        .video-card:hover{transform:translateY(-4px);border-color:rgba(162,22,110,.22);box-shadow:0 10px 24px rgba(15,23,42,.09)}
        .card-thumb{position:relative;height:176px;overflow:hidden;background:#0f172a}
        .thumb-video,.thumb-img{width:100%;height:100%;object-fit:cover;display:block;pointer-events:none}
        .inline-player{position:absolute;inset:0;z-index:3;width:100%;height:100%;object-fit:cover;background:#000}
        .inline-progress{position:absolute;left:0;bottom:0;z-index:4;width:0;height:3px;background:#22c55e;opacity:0}
        .video-card.is-counting .inline-progress{opacity:1;width:100%;transition:width var(--preview-duration,3s) linear}
        .video-card.is-playing .thumb-shade,.video-card.is-playing .lock-wrap,.video-card.is-playing .badge-premium{display:none}
        .thumb-shade{position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.06),rgba(0,0,0,.34))}
        .badge-premium{
            position:absolute;top:12px;right:12px;z-index:10;
            display:inline-flex;align-items:center;gap:4px;
            padding:4px 8px;border-radius:10px;
            background:rgba(21,59,249,.6);backdrop-filter:blur(6px);
            color:#fff;font-size:9px;font-weight:900;letter-spacing:.04em;
            box-shadow:0 4px 12px rgba(15,23,42,.2);
        }
        .badge-premium svg{width:10px;height:10px;color:#fbbf24}
        .lock-wrap{
            position:absolute;inset:0;z-index:20;
            display:flex;align-items:center;justify-content:center;
        }
        .lock-circle{
            display:flex;align-items:center;justify-content:center;
            width:48px;height:48px;border-radius:50%;
            background:rgba(0,0,0,.4);backdrop-filter:blur(6px);
            border:1px solid rgba(255,255,255,.22);color:#fff;
        }
        .lock-circle svg{width:20px;height:20px}
        .card-body{padding:12px}
        .card-title{
            margin:0 0 8px;
            font-size:12px;font-weight:800;color:#1e293b;
            white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
        }
        .card-meta{
            display:flex;justify-content:space-between;align-items:center;
            font-size:9px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#94a3b8;
        }
        .views{display:inline-flex;align-items:center;gap:4px}
        .views svg{width:10px;height:10px;color:#f97316}
        .duration{background:#f1f5f9;padding:2px 7px;border-radius:6px;color:#64748b}

        .pagination{
            display:flex;justify-content:center;align-items:center;gap:12px;flex-wrap:wrap;
            padding:24px 16px;
        }
        .page-info{
            font-size:12px;font-weight:900;color:#64748b;
            background:#f1f5f9;padding:10px 16px;border-radius:16px;
        }
        .pager-btns{display:flex;gap:8px}
        .pager-btn{
            display:inline-flex;align-items:center;gap:6px;
            padding:10px 18px;border-radius:16px;
            background:#fff;border:1px solid #e2e8f0;
            color:#334155;font-size:12px;font-weight:900;cursor:pointer;
            box-shadow:0 1px 4px rgba(15,23,42,.05);
            transition:background .15s,opacity .15s;
        }
        .pager-btn:hover{background:#f1f5f9}
        .pager-btn:disabled{opacity:.45;cursor:not-allowed}
        .empty-state{padding:48px 16px;text-align:center;color:#94a3b8;font-size:14px;font-weight:600}

        .overlay{
            position:fixed;inset:0;z-index:100;
            background:rgba(15,23,42,.6);
            backdrop-filter:blur(4px);
            opacity:0;pointer-events:none;
            transition:opacity .3s;
        }
        .overlay.active{opacity:1;pointer-events:auto}

        .bottom-sheet{
            position:fixed;left:0;right:0;bottom:0;z-index:101;
            background:#fff;
            border-radius:32px 32px 0 0;
            padding:32px 24px 36px;
            box-shadow:0 -20px 60px rgba(15,23,42,.25);
            transform:translateY(105%);
            transition:transform .4s cubic-bezier(.4,0,.2,1);
            max-height:90vh;max-height:90dvh;overflow-y:auto;
        }
        .bottom-sheet.active{transform:translateY(0)}
        .grabber{width:48px;height:6px;border-radius:99px;background:#e2e8f0;margin:0 auto 28px}
        .sheet-title{margin:0 0 8px;font-size:24px;font-weight:900;color:#1e293b}
        .sheet-desc{margin:0 0 24px;font-size:14px;font-weight:500;color:#94a3b8;line-height:1.5}
        .package-btn{
            display:flex;justify-content:space-between;align-items:center;gap:12px;
            width:100%;padding:20px;
            background:#fff;border:2px solid #f1f5f9;border-radius:24px;
            cursor:pointer;text-align:left;
            transition:border-color .2s;
        }
        .package-btn:hover{border-color:#0f172a}
        .pkg-left{display:flex;align-items:center;gap:16px;min-width:0}
        .pkg-icon{
            display:flex;align-items:center;justify-content:center;flex-shrink:0;
            width:40px;height:40px;border-radius:12px;
            background:#0f172a;color:#fff;box-shadow:0 6px 14px rgba(15,23,42,.2);
        }
        .pkg-icon svg{width:18px;height:18px}
        .pkg-name{font-size:14px;font-weight:800;color:#1e293b}
        .pkg-price{
            flex-shrink:0;padding:8px 14px;border-radius:12px;
            background:#0f172a;color:#fff;font-size:12px;font-weight:900;
        }
        .pay-head{text-align:center}
        .pay-icon{
            display:flex;align-items:center;justify-content:center;
            width:80px;height:80px;margin:0 auto 24px;border-radius:30px;
            background:#f1f5f9;color:#94a3b8;
        }
        .pay-icon svg{width:34px;height:34px}
        .pay-title{margin:0 0 8px;font-size:20px;font-weight:900;color:#1e293b}
        .pay-desc{margin:0 0 20px;font-size:14px;font-weight:500;color:#94a3b8}
        .phone-input{
            width:100%;padding:18px 20px;margin-bottom:6px;
            background:#f8fafc;border:2px solid #f1f5f9;border-radius:24px;
            outline:0;text-align:center;
            font-size:20px;font-weight:800;letter-spacing:.12em;color:#0f172a;
            transition:border-color .15s;
        }
        .phone-input:focus{border-color:#22c55e}
        .phone-hint{min-height:18px;margin:0 0 12px;font-size:11px;font-weight:600;color:#94a3b8;text-align:center}
        .phone-hint.ok{color:#16a34a}
        .phone-hint.bad{color:#dc2626}
        .err{
            margin:0 0 12px;padding:10px 12px;border-radius:12px;
            background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;
            font-size:12px;font-weight:700;line-height:1.4;text-align:center;
        }
        .pay-btn{
            display:flex;align-items:center;justify-content:center;gap:10px;
            width:100%;padding:18px;border:0;border-radius:24px;
            background:#a2166e;color:#fff;
            font-size:17px;font-weight:900;cursor:pointer;
            box-shadow:0 14px 30px rgba(162,22,110,.25);
            transition:opacity .2s,transform .12s;
        }
        .pay-btn:active{transform:scale(.99)}
        .pay-btn:disabled{opacity:.65;cursor:not-allowed}
        .spinner{
            display:inline-block;width:24px;height:24px;flex-shrink:0;
            border:4px solid #f1f5f9;border-top-color:#22c55e;border-radius:50%;
            animation:spin .8s linear infinite;
        }
        .spinner-sm{width:18px;height:18px;border-width:3px}
        .state-box{text-align:center;padding:8px 0}
        .state-title{margin:0 0 8px;font-size:20px;font-weight:900;color:#1e293b}
        .state-desc{margin:0 0 20px;font-size:13px;font-weight:500;color:#94a3b8;line-height:1.5}
        .state-redirect{display:flex;align-items:center;justify-content:center;gap:10px;font-size:12px;color:#94a3b8}
        .retry-btn{
            display:inline-flex;align-items:center;justify-content:center;
            padding:14px 28px;border:0;border-radius:18px;
            background:#0f172a;color:#fff;font-size:14px;font-weight:900;cursor:pointer;
        }
        @keyframes spin{to{transform:rotate(360deg)}}
        {$pinWaitCss}


        @media (min-width:768px){
            .glass-nav{padding:20px 24px}
            .brand{font-size:28px}
            .refresh-btn{font-size:12px;padding:10px 16px}
            .topbar{margin-bottom:18px}
            .marquee-bar{padding:9px 16px}
            .marquee-bar marquee{font-size:13px}
            .featured-wrap{padding:16px 24px 0}
            .featured{height:208px;padding:40px 48px;border-radius:36px}
            .featured-eyebrow{font-size:12px}
            .featured-title{font-size:44px}
            .video-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:20px;padding:24px}
            .card-thumb{height:190px}
            .bottom-sheet{padding:36px 40px 44px}
            .sheet-title{font-size:28px}
        }
        @media (min-width:1024px){
            .video-grid{grid-template-columns:repeat(4,minmax(0,1fr))}
        }
        @media (min-width:1280px){
            .video-grid{grid-template-columns:repeat(5,minmax(0,1fr))}
        }
    </style>
</head>
<body>

<header class="glass-nav">
    <div class="header-inner">
        <div class="topbar">
            <h1 class="brand">{$pageTitle}</h1>
            <button type="button" class="refresh-btn" onclick="openSheet()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M21 12a9 9 0 11-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                Lipia Sasa
            </button>
        </div>
        <div class="search-wrap">
            <div class="search-box">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input id="searchInput" type="text" placeholder="Tafuta videos hapa..." autocomplete="off">
            </div>
            <div class="marquee-bar">
                <span class="marquee-label"><span class="live-dot"></span> MSAADA:</span>
                <marquee scrollamount="4.5">Video mpya zinaongezwa mara kwa mara. Lipia mara moja ufurahie video zote bila kikomo.</marquee>
            </div>
        </div>
    </div>
</header>

<main class="container">
    <div class="featured-wrap">
        <div class="featured">
            <p class="featured-eyebrow">Video Mpya Kila Siku. Enjoy</p>
            <h2 class="featured-title">MAUDHUI MPYA ZA UTAMU</h2>
        </div>
    </div>

    <div class="video-grid" id="videoGrid">
        {$cardsHtml}
    </div>

    <div class="empty-state is-hidden" id="emptyState">Hakuna video inayolingana na utafutaji wako.</div>

    <div class="pagination" id="pagination">
        <span class="page-info" id="pageInfo">Ukurasa 1 kati ya 1</span>
        <div class="pager-btns">
            <button type="button" class="pager-btn" id="prevBtn">Prev</button>
            <button type="button" class="pager-btn" id="nextBtn">Next</button>
        </div>
    </div>
</main>

<button type="button" class="floating-whatsapp" data-open-payment onclick="openSheet()" aria-label="Jiunge WhatsApp">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.5 11.5a8.5 8.5 0 0 1-12.7 7.4L3 20l1.2-4.5a8.5 8.5 0 1 1 16.3-4Z"/><path d="M8.5 7.6c.3-.2.8-.1 1 .3l1 2-1 1.2c.8 1.4 1.8 2.4 3.3 3.1l1.2-1 2 .9c.4.2.5.6.3 1-.4 1-1.2 1.4-2.4 1.2-3.8-.7-6.8-3.8-7.2-6.6-.1-1 .5-1.8 1.8-2.1Z" fill="currentColor" stroke="none"/></svg>
    Jiunge WhatsApp
</button>

<div class="overlay" id="overlay" onclick="closeSheet()"></div>

<div class="bottom-sheet" id="sheet" role="dialog" aria-modal="true" aria-label="Malipo">
    <div class="grabber"></div>

    <section id="pricingUI">
        <h2 class="sheet-title">Pata Uhuru Kamili!</h2>
        <p class="sheet-desc">Chagua kifurushi chako ufurahie video zote bila kikomo.</p>
        <button type="button" class="package-btn" onclick="showPayForm()">
            <span class="pkg-left">
                <span class="pkg-icon">
                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M13 2L4 14h6l-1 8 9-12h-6l1-8z"/></svg>
                </span>
                <span class="pkg-name">Video zote za {$pageTitle}</span>
            </span>
            <span class="pkg-price">{$formattedPrice}/=</span>
        </button>
    </section>

    <section id="payForm" class="is-hidden">
        <div class="pay-head">
            <div class="pay-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M11 18h2"/></svg>
            </div>
            <h2 class="pay-title">Lipia Kirahisi</h2>
            <p class="pay-desc">Weka namba yako ya simu kuanza.</p>
        </div>
        <div id="errMsg" class="err" hidden></div>
        <input id="phone" class="phone-input" type="tel" inputmode="tel" autocomplete="tel" placeholder="07XXXXXXXX">
        <p class="phone-hint" id="phoneHint">Mfano: 07XXXXXXXX au 06XXXXXXXX</p>
        <button type="button" id="payBtn" class="pay-btn" onclick="initiatePayment()">
            <span id="payTxt">LIPA SASA</span>
            <span id="paySpin" class="spinner spinner-sm" hidden></span>
        </button>
    </section>

    <section id="pollingUI" class="is-hidden">
        {$pinWaitHtml}
    </section>

    <section id="successUI" class="is-hidden">
        <div class="state-box pw-standalone">
            {$successMark}
            <h2 class="state-title">Malipo Yamekamilika!</h2>
            <p class="state-desc">Asante. Unaelekezwa kwenye maudhui kamili...</p>
            <div class="state-redirect"><span class="spinner spinner-sm"></span> Subiri kidogo...</div>
        </div>
    </section>

    <section id="failUI" class="is-hidden">
        <div class="state-box pw-standalone">
            {$failedMark}
            <h2 class="state-title">Malipo Hayakufaulu</h2>
            <p class="state-desc" id="failTxt">Malipo hayajakamilika. Tafadhali jaribu tena.</p>
            <button type="button" class="retry-btn" onclick="retryPayment()">Jaribu Tena</button>
        </div>
    </section>
</div>

<script>
    var pageId = {$page->id};
    var pagePrice = {$price};
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    var overlay = document.getElementById('overlay');
    var sheet = document.getElementById('sheet');
    var pricingUI = document.getElementById('pricingUI');
    var payForm = document.getElementById('payForm');
    var pollingUI = document.getElementById('pollingUI');
    var successUI = document.getElementById('successUI');
    var failUI = document.getElementById('failUI');
    var errMsg = document.getElementById('errMsg');
    var phone = document.getElementById('phone');
    var phoneHint = document.getElementById('phoneHint');
    var payBtn = document.getElementById('payBtn');
    var payTxt = document.getElementById('payTxt');
    var paySpin = document.getElementById('paySpin');
    var pollTimer = document.getElementById('pollTimer');
    var pollBar = document.getElementById('pollBar');
{$pinWaitJs}
    var failTxt = document.getElementById('failTxt');

    var pollingInterval = null;
    var countdownInterval = null;
    var activeTransactionId = null;
    var previewTimer = null;
    var playingCard = null;
    var previewMilliseconds = {$previewMilliseconds};

    function startPreview(card) {
        var url = card.dataset.video;
        if (!url) {
            openSheet();
            return;
        }
        if (playingCard === card) {
            return;
        }

        stopInlinePreview();

        var thumb = card.querySelector('.card-thumb');
        var player = document.createElement('video');
        player.className = 'inline-player';
        player.src = url;
        player.playsInline = true;
        player.setAttribute('playsinline', '');
        player.setAttribute('webkit-playsinline', '');
        player.preload = 'auto';
        player.muted = false;
        thumb.appendChild(player);

        card.style.setProperty('--preview-duration', (previewMilliseconds / 1000) + 's');
        playingCard = card;
        card.classList.add('is-playing');

        player.addEventListener('playing', function () {
            if (playingCard !== card || card.classList.contains('is-counting')) {
                return;
            }
            void card.offsetWidth;
            card.classList.add('is-counting');
            if (previewTimer) {
                clearTimeout(previewTimer);
            }
            previewTimer = setTimeout(function () {
                stopInlinePreview();
                openSheet();
            }, previewMilliseconds);
        });

        var playPromise = player.play();
        if (playPromise && playPromise.catch) {
            playPromise.catch(function () {
                player.muted = true;
                player.play().catch(function () {});
            });
        }

        previewTimer = setTimeout(function () {
            stopInlinePreview();
            openSheet();
        }, Math.max(previewMilliseconds, 15000));
    }

    function stopInlinePreview() {
        if (previewTimer) {
            clearTimeout(previewTimer);
            previewTimer = null;
        }
        if (!playingCard) {
            return;
        }
        var player = playingCard.querySelector('.inline-player');
        if (player) {
            try {
                player.pause();
            } catch (e) {}
            player.removeAttribute('src');
            player.load();
            player.remove();
        }
        playingCard.classList.remove('is-playing', 'is-counting');
        playingCard = null;
    }

    function finishPreview() {
        stopInlinePreview();
    }

    function showSection(section) {
        pricingUI.classList.toggle('is-hidden', section !== pricingUI);
        payForm.classList.toggle('is-hidden', section !== payForm);
        pollingUI.classList.toggle('is-hidden', section !== pollingUI);
        successUI.classList.toggle('is-hidden', section !== successUI);
        failUI.classList.toggle('is-hidden', section !== failUI);
    }

    function openSheet() {
        overlay.classList.add('active');
        sheet.classList.add('active');
        hideError();
        if (!activeTransactionId) {
            showSection(pricingUI);
        }
    }

    function closeSheet() {
        overlay.classList.remove('active');
        sheet.classList.remove('active');
    }

    function showPayForm() {
        hideError();
        showSection(payForm);
        setTimeout(function () { phone.focus(); }, 250);
    }

    function showError(text) {
        errMsg.textContent = text;
        errMsg.hidden = false;
    }

    function hideError() {
        errMsg.hidden = true;
    }

    function setPaying(paying) {
        payBtn.disabled = paying;
        payTxt.hidden = paying;
        paySpin.hidden = !paying;
    }

    function validatePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        return value.length === 9 || value.length === 10;
    }

    function normalizePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        if (value.length === 9) {
            value = '0' + value;
        }
        if (value.length === 10 && value[0] === '7') {
            value = '0' + value;
        }
        return value;
    }

    phone.addEventListener('input', function () {
        var value = phone.value.replace(/[^0-9]/g, '');
        var ok = value.length === 9 || value.length === 10;
        phoneHint.textContent = ok ? '✓ Namba sahihi' : 'Mfano: 07XXXXXXXX au 06XXXXXXXX';
        phoneHint.className = 'phone-hint' + (ok ? ' ok' : '');
    });

    async function resolveUhondoAccessUrl(transactionId) {
        try {
            const response = await fetch('/api/uhondo-access/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ transaction_id: String(transactionId) }),
            });

            const data = await response.json();

            if (response.ok && data.status === 'success' && data.access_url) {
                return data.access_url;
            }

            return data.redirect_url || 'https://uhondo.site/';
        } catch (error) {
            console.error('Uhondo access error:', error);
            return 'https://uhondo.site/';
        }
    }

    function stopPolling() {
        if (pollingInterval) {
            clearInterval(pollingInterval);
            pollingInterval = null;
        }
        if (countdownInterval) {
            clearInterval(countdownInterval);
            countdownInterval = null;
        }
    }

    async function initiatePayment() {
        var value = phone.value.trim();

        if (!validatePhone(value)) {
            showError('Tafadhali weka namba ya simu sahihi (07XXXXXXXX au 06XXXXXXXX).');
            return;
        }

        hideError();
        setPaying(true);

        try {
            const response = await fetch('/api/payments/create-order', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    page_id: String(pageId),
                    buyer_phone: normalizePhone(value),
                }),
            });

            const data = await response.json();

            if (!response.ok || data.status !== 'success') {
                showError(data.message || 'Imeshindwa kuanzisha malipo. Jaribu tena.');
                setPaying(false);
                return;
            }

            activeTransactionId = data.data.transaction_id;
            setPaying(false);
            showSection(pollingUI);
            startPolling(activeTransactionId);
        } catch (error) {
            console.error('Payment error:', error);
            showError('Hitilafu ya mtandao. Jaribu tena.');
            setPaying(false);
        }
    }

    function startPolling(transactionId) {
        stopPolling();
        var seconds = 120;
        var ticks = 0;
        setPinWaitSeconds(pollTimer, pollBar, seconds, 120);

        countdownInterval = setInterval(function () {
            seconds--;
            if (seconds < 0) {
                seconds = 0;
            }
            setPinWaitSeconds(pollTimer, pollBar, seconds, 120);
        }, 1000);

        pollingInterval = setInterval(async function () {
            ticks++;

            try {
                const statusResponse = await fetch('/api/payments/check-status', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    body: JSON.stringify({ transaction_id: transactionId }),
                });

                if (statusResponse.headers.get('content-type')?.includes('application/json')) {
                    const statusData = await statusResponse.json();

                    if (statusResponse.ok && statusData.status === 'success') {
                        var status = (statusData.payment_status || '').toUpperCase();

                        if (status === 'COMPLETED') {
                            stopPolling();
                            activeTransactionId = null;
                            showSection(successUI);
                            setTimeout(async function () {
                                window.location.href = await resolveUhondoAccessUrl(transactionId);
                            }, 1500);
                            return;
                        }

                        if (status === 'CANCELLED' || status === 'REJECTED' || status === 'FAILED' || status === 'USERCANCELLED') {
                            stopPolling();
                            activeTransactionId = null;
                            showSection(failUI);
                            return;
                        }
                    }
                }
            } catch (e) {
                console.error('Status check error:', e);
            }

            if (ticks >= 30) {
                stopPolling();
                activeTransactionId = null;
                failTxt.textContent = 'Malipo yamechukua muda mrefu. Tafadhali jaribu tena.';
                showSection(failUI);
            }
        }, 4000);
    }

    function retryPayment() {
        activeTransactionId = null;
        setPaying(false);
        showPayForm();
    }

    // Video cards
    var allCards = Array.prototype.slice.call(document.querySelectorAll('.video-card'));
    var searchInput = document.getElementById('searchInput');
    var pageInfo = document.getElementById('pageInfo');
    var prevBtn = document.getElementById('prevBtn');
    var nextBtn = document.getElementById('nextBtn');
    var pagination = document.getElementById('pagination');
    var emptyState = document.getElementById('emptyState');
    var pageSize = 20;
    var currentPage = 1;
    var filteredCards = allCards.slice();

    allCards.forEach(function (card) {
        card.addEventListener('click', function () {
            startPreview(card);
        });
    });

    allCards.forEach(function (card) {
        var video = card.querySelector('.thumb-video');
        if (!video) {
            video = document.createElement('video');
            video.preload = 'metadata';
            video.muted = true;
            video.src = card.dataset.video;
        }
        var showDuration = function () {
            if (!isFinite(video.duration) || video.duration <= 0) {
                return;
            }
            var mins = Math.floor(video.duration / 60);
            var secs = Math.floor(video.duration % 60);
            var el = card.querySelector('.duration');
            if (el) {
                el.textContent = mins + ':' + String(secs).padStart(2, '0');
            }
        };
        if (video.readyState >= 1) {
            showDuration();
        } else {
            video.addEventListener('loadedmetadata', showDuration, { once: true });
        }
    });

    function renderPagination() {
        var totalPages = Math.max(1, Math.ceil(filteredCards.length / pageSize));
        if (currentPage > totalPages) {
            currentPage = totalPages;
        }

        allCards.forEach(function (card) {
            card.classList.add('is-hidden');
        });

        var start = (currentPage - 1) * pageSize;
        filteredCards.slice(start, start + pageSize).forEach(function (card) {
            card.classList.remove('is-hidden');
        });

        pageInfo.textContent = 'Ukurasa ' + currentPage + ' kati ya ' + totalPages;
        prevBtn.disabled = currentPage <= 1;
        nextBtn.disabled = currentPage >= totalPages;

        var hasResults = filteredCards.length > 0;
        emptyState.classList.toggle('is-hidden', hasResults);
        pagination.classList.toggle('is-hidden', !hasResults);
    }

    searchInput.addEventListener('input', function () {
        var query = searchInput.value.trim().toLowerCase();
        filteredCards = allCards.filter(function (card) {
            return (card.dataset.title || '').toLowerCase().indexOf(query) !== -1;
        });
        currentPage = 1;
        renderPagination();
    });

    prevBtn.addEventListener('click', function () {
        if (currentPage > 1) {
            currentPage--;
            renderPagination();
        }
    });

    nextBtn.addEventListener('click', function () {
        if (currentPage * pageSize < filteredCards.length) {
            currentPage++;
            renderPagination();
        }
    });

    renderPagination();
</script>
</body>
</html>
HTML;

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Serve a portrait fullscreen video reel page (TikTok-style) with the
     * uploaded video and a translucent payment sheet.
     */
    private function serveReelPage(Page $page)
    {
        $videos = collect($page->videos ?: [])->filter();
        if ($videos->isEmpty() && $page->video_path) {
            $videos = collect([$page->video_path]);
        }

        $videoUrls = $videos->keys()->map(function (int $index) use ($page): string {
            return route('api.page-videos.stream', [$page, 'index' => $index], false);
        });
        $videoUrlsJson = $videoUrls->values()->toJson();
        $slideCount = $videoUrls->count();
        $price = $page->price ?? 0;
        $formattedPrice = number_format((float) $price);
        $csrfToken = csrf_token();
        $paymentDelay = ($page->payment_delay ?? 0) > 0 ? $page->payment_delay : 4;
        $paymentDelayMs = $paymentDelay * 1000;

        $slidesHtml = '';

        foreach ($videoUrls->values() as $index => $videoUrl) {
            $active = $index === 0 ? ' is-active' : '';
            $autoPlay = $index === 0 ? ' autoplay' : '';
            $slidesHtml .= '<div class="slide'.$active.'" data-i="'.$index.'">'
                .'<video class="slide-video" playsinline webkit-playsinline muted loop preload="'.($index === 0 ? 'auto' : 'none').'"'.$autoPlay.' src="'.$videoUrl.'"></video>'
                .'</div>';
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
    <meta name="theme-color" content="#143bff">
    <meta name="csrf-token" content="{$csrfToken}">
    <title>{$page->title}</title>
    <style>
        *,*::before,*::after{box-sizing:border-box}
        html,body{margin:0;padding:0;height:100%}

        :root{
          --c-primary:#1668ff;
          --c-accent:#0a3fa8;
          --glass:rgba(9,20,44,.52);
          --glass-line:rgba(255,255,255,.16);
          --txt:#f2f6ff;
          --txt-dim:rgba(228,238,255,.74);
        }

        body{
          background:#000;
          color:var(--txt);
          font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;
          overflow:hidden;
          overscroll-behavior:none;
          -webkit-tap-highlight-color:transparent;
          -webkit-font-smoothing:antialiased;
        }

        .stage{
          position:fixed;
          top:0;right:0;bottom:0;left:0;
          overflow:hidden;
          background:#000;
        }

        .reel{
          position:absolute;
          top:0;right:0;bottom:0;left:0;
          overflow:hidden;
          background:radial-gradient(120% 90% at 50% 35%,#0e1b36 0%,#04060c 100%);
        }
        .reel.is-playing{background:#000}

        @media (min-aspect-ratio:10/16){
          .reel{
            top:50%;left:50%;right:auto;bottom:auto;
            width:56.25vh;  height:100vh;
            width:56.25dvh; height:100dvh;
            transform:translate(-50%,-50%);
          }
        }

        .slide{
          position:absolute;
          inset:0;
          transform:translate3d(100%,0,0);
          transition:transform .5s cubic-bezier(.4,0,.2,1);
          will-change:transform;
          backface-visibility:hidden;
          background:#000;
        }
        .slide.is-active{transform:translate3d(0,0,0);z-index:2}
        .slide.is-prev{transform:translate3d(-100%,0,0);z-index:1}

        .slide-video{
          position:absolute;inset:0;
          width:100%;height:100%;
          object-fit:cover;
          display:block;
          background:#000;
        }

        /* ─────────────── payment sheet ─────────────── */
        .sheet-wrap{
          position:fixed;inset:0;z-index:60;
          display:flex;align-items:center;justify-content:center;
          padding:18px;
          background:rgba(0,0,0,.28);
          animation:fadeIn .25s ease both;
        }
        .sheet-wrap[hidden]{display:none}

        .sheet{
          width:100%;
          max-width:300px;
          padding:18px 16px 16px;
          background:var(--glass);
          backdrop-filter:blur(18px) saturate(150%);
          -webkit-backdrop-filter:blur(18px) saturate(150%);
          border:1px solid var(--glass-line);
          border-radius:18px;
          box-shadow:0 18px 46px rgba(0,0,0,.5);
          animation:popIn .32s cubic-bezier(.22,1.2,.36,1) both;
          max-height:82vh;
          max-height:82dvh;
          overflow-y:auto;
          text-align:center;
        }

        .sheet-title{
          margin:0 0 6px;
          font-size:13.5px;line-height:1.35;font-weight:800;
          letter-spacing:.2px;
        }
        .sheet-desc{
          margin:0 0 11px;
          font-size:11px;line-height:1.5;
          color:var(--txt-dim);
        }

        .price{
          display:flex;align-items:baseline;justify-content:center;gap:5px;
          margin:0 auto 12px;padding:6px 15px;width:fit-content;
          border-radius:99px;
          background:linear-gradient(135deg,var(--c-primary),var(--c-accent));
          box-shadow:0 5px 16px rgba(22,104,255,.34);
        }
        .price b{font-size:19px;font-weight:800;letter-spacing:-.4px}
        .price span{font-size:10.5px;font-weight:600;opacity:.9}

        .err{
          margin:0 0 10px;padding:8px 10px;
          border-radius:10px;
          background:rgba(220,38,38,.22);
          border:1px solid rgba(248,113,113,.5);
          color:#ffd9d9;font-size:12px;font-weight:700;line-height:1.4;
        }
        .err[hidden]{display:none}

        .fld-label{
          display:block;margin:0 0 6px;
          font-size:9.5px;font-weight:700;
          letter-spacing:.8px;text-transform:uppercase;
          color:var(--txt-dim);text-align:left;
        }
        .fld{
          display:flex;align-items:stretch;
          border:1.5px solid rgba(255,255,255,.2);
          border-radius:14px;
          background:rgba(255,255,255,.09);
          overflow:hidden;
          transition:border-color .18s,box-shadow .18s;
        }
        .fld:focus-within{
          border-color:var(--c-primary);
          box-shadow:0 0 0 3px rgba(22,104,255,.25);
        }
        .fld-cc{
          display:grid;place-items:center;
          padding:0 10px;
          font-size:13px;font-weight:700;
          color:#fff;
          background:rgba(255,255,255,.1);
          border-right:1px solid rgba(255,255,255,.14);
        }
        .fld input{
          flex:1;min-width:0;
          padding:11px 11px;
          border:0;outline:0;background:transparent;
          color:#fff;font-size:15px;font-weight:600;letter-spacing:.5px;
          font-family:inherit;
        }
        .fld input::placeholder{color:rgba(255,255,255,.4);font-weight:500;letter-spacing:.3px;font-size:13px}

        .fld-hint{
          margin:6px 2px 0;
          font-size:10.5px;line-height:1.4;
          color:var(--txt-dim);
          min-height:15px;text-align:left;
        }
        .fld-hint.ok{color:#7dffb0}
        .fld-hint.bad{color:#ff9d9d;font-weight:700}

        .btn{
          width:100%;margin-top:12px;
          padding:12px 16px;
          display:flex;align-items:center;justify-content:center;gap:9px;
          border:0;border-radius:12px;
          background:linear-gradient(135deg,var(--c-primary),var(--c-accent));
          color:#fff;font-size:14.5px;font-weight:800;font-family:inherit;
          letter-spacing:.3px;cursor:pointer;
          box-shadow:0 6px 20px rgba(22,104,255,.4);
          transition:transform .12s,opacity .2s;
        }
        .btn:active{transform:scale(.985)}
        .btn:disabled{opacity:.6;cursor:not-allowed}

        .spin{
          width:17px;height:17px;flex:none;
          border:2.2px solid rgba(255,255,255,.35);
          border-top-color:#fff;border-radius:50%;
          animation:spin .7s linear infinite;
        }
        .spin[hidden]{display:none}

        .st-ico{font-size:34px;text-align:center;margin:2px 0 8px;line-height:1}
        .st-ico.ok{filter:drop-shadow(0 4px 14px rgba(34,197,94,.5))}
        .st-ico.bad{filter:drop-shadow(0 4px 14px rgba(248,113,113,.4))}
        .st-title{margin:0 0 6px;font-size:15px;font-weight:800;text-align:center}
        .st-body{margin:0 0 11px;font-size:11.5px;line-height:1.5;color:var(--txt-dim);text-align:center}
        .st-tip{
          display:flex;align-items:center;gap:8px;
          padding:9px 10px;margin-bottom:11px;
          border-radius:10px;
          background:rgba(22,104,255,.16);
          border:1px solid rgba(22,104,255,.34);
          font-size:10.5px;line-height:1.4;color:#dfe9ff;text-align:left;
        }
        .st-tip svg{width:14px;height:14px;flex:none;color:var(--c-primary)}
        .st-poll{margin:10px 0 0;font-size:10.5px;text-align:center;color:var(--txt-dim)}
        .st-redir{
          display:flex;align-items:center;justify-content:center;gap:8px;
          font-size:11.5px;color:var(--txt-dim);
        }
        .dots{display:flex;gap:6px;justify-content:center;margin-top:3px}
        .dots span{
          width:7px;height:7px;border-radius:50%;
          background:var(--c-primary);
          animation:bounce 1.3s infinite ease-in-out both;
        }
        .dots span:nth-child(2){animation-delay:.18s}
        .dots span:nth-child(3){animation-delay:.36s}

        @keyframes fadeIn{from{opacity:0}to{opacity:1}}
        @keyframes popIn{from{opacity:0;transform:scale(.9)}to{opacity:1;transform:scale(1)}}
        @keyframes spin{to{transform:rotate(360deg)}}
        @keyframes bounce{0%,80%,100%{transform:scale(.55);opacity:.45}40%{transform:scale(1);opacity:1}}

        @media (prefers-reduced-motion:reduce){
          .sheet,.sheet-wrap{animation-duration:.01ms}
          .dots span{animation:none}
        }
    </style>
</head>
<body>

<!-- ═══ FULLSCREEN PORTRAIT REEL SLIDER ═══ -->
<main class="stage" id="stage" aria-label="Video">
  <div class="reel" id="reel">
    {$slidesHtml}
  </div>
</main>

<!-- ═══ TRANSLUCENT PAYMENT SHEET ═══ -->
<div class="sheet-wrap" id="sheetWrap" role="dialog" aria-modal="true" aria-label="Malipo" hidden>
  <div class="sheet" id="sheet">
    <!-- form -->
    <section id="secForm">
      <h1 class="sheet-title">WEKA NAMBA YA SIMU KULIPIA</h1>
      <p class="sheet-desc">Lipia mara moja kuendelea kuona maudhui kamili.</p>

      <div class="price">
        <b>{$formattedPrice}</b><span>TZS</span>
      </div>

      <div class="err" id="errMsg" hidden></div>

      <label class="fld-label" for="phone">Namba ya Simu</label>
      <div class="fld">
        <span class="fld-cc">+255</span>
        <input id="phone" type="tel" inputmode="tel" autocomplete="tel"
               placeholder="07XXXXXXXX au 06XXXXXXXX" enterkeyhint="go">
      </div>
      <p class="fld-hint" id="phoneHint">Mfano: 07XXXXXXXX au 06XXXXXXXX</p>

      <button class="btn" id="payBtn" type="button">
        <span id="payTxt">Lipia Sasa</span>
        <span class="spin" id="paySpin" hidden></span>
      </button>
    </section>

    <!-- waiting -->
    <section id="secWait" hidden>
      <div class="st-ico">📱</div>
      <h2 class="st-title">Angalia Simu Yako</h2>
      <p class="st-body">Ombi la malipo limetumwa. Ingiza PIN yako kwenye simu kukamilisha malipo.</p>
      <div class="st-tip">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <span id="waitPhone">Jibu ujumbe wa USSD kwenye simu yako.</span>
      </div>
      <div class="dots"><span></span><span></span><span></span></div>
      <p class="st-poll" id="pollTxt">Inangoja uthibitisho...</p>
    </section>

    <!-- success -->
    <section id="secOk" hidden>
      <div class="st-ico ok">✅</div>
      <h2 class="st-title">Malipo Yamekamilika!</h2>
      <p class="st-body">Asante. Unaelekezwa kwenye maudhui kamili...</p>
      <div class="st-redir"><span class="spin"></span> Subiri kidogo...</div>
    </section>

    <!-- failed -->
    <section id="secFail" hidden>
      <div class="st-ico bad">⚠️</div>
      <h2 class="st-title">Malipo Hayakufaulu</h2>
      <p class="st-body" id="failTxt">Malipo hayajakamilika. Tafadhali jaribu tena.</p>
      <button class="btn" id="retryBtn" type="button">Jaribu Tena</button>
    </section>
  </div>
</div>

<script>
    var sheetWrap = document.getElementById('sheetWrap');
    var secForm = document.getElementById('secForm');
    var secWait = document.getElementById('secWait');
    var secOk = document.getElementById('secOk');
    var secFail = document.getElementById('secFail');
    var errMsg = document.getElementById('errMsg');
    var phone = document.getElementById('phone');
    var phoneHint = document.getElementById('phoneHint');
    var payBtn = document.getElementById('payBtn');
    var payTxt = document.getElementById('payTxt');
    var paySpin = document.getElementById('paySpin');
    var retryBtn = document.getElementById('retryBtn');
    var pollTxt = document.getElementById('pollTxt');

    var pageId = {$page->id};
    var pagePrice = {$price};
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    function showSection(section) {
        secForm.hidden = section !== secForm;
        secWait.hidden = section !== secWait;
        secOk.hidden = section !== secOk;
        secFail.hidden = section !== secFail;
    }

    function showError(text) {
        errMsg.textContent = text;
        errMsg.hidden = false;
    }

    function hideError() {
        errMsg.hidden = true;
    }

    function setPaying(paying) {
        payBtn.disabled = paying;
        payTxt.hidden = paying;
        paySpin.hidden = !paying;
    }

    function openSheet() {
        sheetWrap.hidden = false;
        hideError();
        showSection(secForm);
        setPaying(false);
        setTimeout(function () { phone.focus(); }, 350);
    }

    function validatePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        return value.length === 9 || value.length === 10;
    }

    phone.addEventListener('input', function () {
        var value = phone.value.replace(/[^0-9]/g, '');
        phoneHint.textContent = value.length === 9 || value.length === 10 ? '✓ Namba sahihi' : 'Mfano: 07XXXXXXXX au 06XXXXXXXX';
        phoneHint.className = 'fld-hint' + (value.length === 9 || value.length === 10 ? ' ok' : '');
    });

    function normalizePhone(value) {
        value = value.replace(/[^0-9]/g, '');
        if (value.length === 9) {
            value = '0' + value;
        }
        if (value.length === 10 && value[0] === '7') {
            value = '0' + value;
        }
        return value;
    }

    async function resolveUhondoAccessUrl(transactionId) {
        try {
            const response = await fetch('/api/uhondo-access/create', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ transaction_id: String(transactionId) }),
            });

            const data = await response.json();

            if (response.ok && data.status === 'success' && data.access_url) {
                return data.access_url;
            }

            return data.redirect_url || 'https://uhondo.site/';
        } catch (error) {
            console.error('Uhondo access error:', error);
            return 'https://uhondo.site/';
        }
    }

    payBtn.addEventListener('click', async function () {
        var value = phone.value.trim();

        if (!validatePhone(value)) {
            showError('Tafadhali weka namba ya simu sahihi (07XXXXXXXX au 06XXXXXXXX).');
            return;
        }

        hideError();
        setPaying(true);

        try {
            const response = await fetch('/api/payments/create-order', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    page_id: String(pageId),
                    buyer_phone: normalizePhone(value),
                }),
            });

            const data = await response.json();

            if (!response.ok || data.status !== 'success') {
                showError(data.message || 'Imeshindwa kuanzisha malipo. Jaribu tena.');
                setPaying(false);
                return;
            }

            var transactionId = data.data.transaction_id;
            showSection(secWait);
            pollTxt.textContent = 'Inangoja uthibitisho...';

            var pollCount = 0;
            var maxPolls = 30;
            var interval = setInterval(async function () {
                pollCount++;

                try {
                    const statusResponse = await fetch('/api/payments/check-status', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-Token': csrfToken,
                        },
                        body: JSON.stringify({ transaction_id: transactionId }),
                    });

                    if (!statusResponse.headers.get('content-type')?.includes('application/json')) {
                        return;
                    }

                    const statusData = await statusResponse.json();

                    if (statusResponse.ok && statusData.status === 'success') {
                        var status = (statusData.payment_status || '').toUpperCase();

                        if (status === 'COMPLETED') {
                            clearInterval(interval);
                            showSection(secOk);
                            setTimeout(async function () {
                                window.location.href = await resolveUhondoAccessUrl(transactionId);
                            }, 1800);
                            return;
                        }

                        if (status === 'CANCELLED' || status === 'REJECTED' || status === 'FAILED' || status === 'USERCANCELLED') {
                            clearInterval(interval);
                            showSection(secFail);
                            setPaying(false);
                            return;
                        }
                    }
                } catch (e) {
                    console.error('Status check error:', e);
                }

                if (pollCount >= maxPolls) {
                    clearInterval(interval);
                    showSection(secFail);
                    document.getElementById('failTxt').textContent = 'Malipo yamechukua muda mrefu. Tafadhali jaribu tena.';
                    setPaying(false);
                }
            }, 4000);
        } catch (error) {
            console.error('Payment error:', error);
            showError('Hitilafu ya mtandao. Jaribu tena.');
            setPaying(false);
        }
    });

    retryBtn.addEventListener('click', function () {
        showSection(secForm);
        setPaying(false);
        hideError();
    });

    // ═══ REEL SLIDER ═══
    var slides = Array.prototype.slice.call(document.querySelectorAll('.slide'));
    var current = 0;
    var slideCount = slides.length;
    var touchStartX = null;
    var autoTimer = null;

    function resetAutoTimer() {
        if (autoTimer) {
            clearInterval(autoTimer);
        }
        autoTimer = setInterval(function () {
            if (current < slideCount - 1) {
                setSlide(current + 1);
            } else {
                setSlide(0);
            }
        }, 5000);
    }

    function setSlide(index) {
        if (index < 0 || index >= slideCount || index === current) {
            return;
        }

        var prev = current;

        slides.forEach(function (slide, i) {
            slide.classList.remove('is-active');
            slide.classList.remove('is-prev');
            if (i === index) {
                slide.classList.add('is-active');
            } else if (i < index) {
                slide.classList.add('is-prev');
            }
        });

        current = index;

        var prevVideo = slides[prev] ? slides[prev].querySelector('.slide-video') : null;
        var activeVideo = slides[index].querySelector('.slide-video');

        if (prevVideo) {
            try {
                prevVideo.pause();
                prevVideo.currentTime = 0;
            } catch (e) {}
        }

        if (activeVideo) {
            var play = function () {
                var p = activeVideo.play();
                if (p && p.catch) {
                    p.catch(function () {
                        activeVideo.muted = true;
                        activeVideo.play().catch(function () {});
                    });
                }
            };
            play();
        }

        resetAutoTimer();
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight' && current < slideCount - 1) {
            setSlide(current + 1);
        } else if (e.key === 'ArrowLeft' && current > 0) {
            setSlide(current - 1);
        }
    });

    document.addEventListener('touchstart', function (e) {
        touchStartX = e.changedTouches[0].screenX;
    }, { passive: true });

    document.addEventListener('touchend', function (e) {
        if (touchStartX === null) {
            return;
        }

        var delta = e.changedTouches[0].screenX - touchStartX;
        touchStartX = null;

        if (Math.abs(delta) < 50) {
            return;
        }

        if (delta < 0 && current < slideCount - 1) {
            setSlide(current + 1);
        } else if (delta > 0 && current > 0) {
            setSlide(current - 1);
        }
    }, { passive: true });

    document.addEventListener('DOMContentLoaded', function () {
        resetAutoTimer();

        setTimeout(function () {
            openSheet();
        }, {$paymentDelayMs});
    });
</script>
</body>
</html>
HTML;

        return response($html)
            ->header('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Stream the custom page background video with HTTP range support
     * so browsers can seek and buffer efficiently.
     */
    public function streamVideo(Page $page): BinaryFileResponse
    {
        abort_unless($page->is_active, 404);

        // Reel pages can stream a specific video by index (defaults to first)
        $index = (int) request()->query('index', 0);
        $videos = $page->galleryVideoPaths();
        $videoPath = null;

        if ($index > 0) {
            $videoPath = $videos[$index] ?? null;
        }

        $videoPath = $videoPath ?: ($page->video_path ?: ($videos[0] ?? null));

        abort_unless($videoPath, 404);
        abort_unless(Storage::disk('public')->exists($videoPath), 404);

        return response()
            ->file(Storage::disk('public')->path($videoPath), [
                'Content-Type' => Storage::disk('public')->mimeType($videoPath) ?? 'video/mp4',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }

    /**
     * Immediately store a background video uploaded by the dashboard
     * and return its storage path so the page form can reference it.
     */
    public function uploadVideo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'video' => 'required|file|mimes:mp4,webm,ogv|max:512000', // 500MB
        ]);

        $videoPath = $request->file('video')->store('videos', 'public');

        if (! $this->isStoredVideoIntact($videoPath)) {
            Storage::disk('public')->delete($videoPath);

            return response()->json([
                'status' => 'error',
                'message' => 'The video upload was incomplete or corrupted. Please try again.',
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'data' => ['video_path' => $videoPath],
        ]);
    }

    /**
     * Immediately store a thumbnail image uploaded by the dashboard
     * and return its storage path so the page form can reference it.
     */
    public function uploadThumbnail(Request $request): JsonResponse
    {
        $request->validate([
            'thumbnail' => 'required|file|mimes:jpg,jpeg,png,webp|max:5120', // 5MB
        ]);

        $thumbnailPath = $request->file('thumbnail')->store('thumbnails', 'public');

        return response()->json([
            'status' => 'success',
            'data' => ['thumbnail_path' => $thumbnailPath],
        ]);
    }

    /**
     * Stream a stored video thumbnail image for a page.
     */
    public function streamThumbnail(Page $page, int $index): BinaryFileResponse
    {
        abort_unless($page->is_active, 404);

        $thumbnailPath = $page->galleryThumbnailPaths()[$index] ?? null;
        abort_unless(is_string($thumbnailPath) && $thumbnailPath !== '', 404);
        abort_unless(Storage::disk('public')->exists($thumbnailPath), 404);

        return response()
            ->file(Storage::disk('public')->path($thumbnailPath), [
                'Content-Type' => Storage::disk('public')->mimeType($thumbnailPath) ?? 'image/jpeg',
                'Cache-Control' => 'public, max-age=3600',
            ]);
    }

    /**
     * Delete a page with its own uploaded videos and thumbnails.
     * Shared bucket videos are only unlinked, never deleted.
     */
    private function deletePageAndFiles(Page $page): void
    {
        $ownFiles = collect($page->videos ?? [])
            ->push($page->video_path)
            ->merge($page->thumbnails ?? [])
            ->filter(fn ($path): bool => is_string($path) && $path !== '')
            ->unique()
            ->all();

        Storage::disk('public')->delete($ownFiles);

        $page->bucketVideos()->detach();
        $page->delete();
    }

    /**
     * Validation rules for the ordered list of bucket videos a gallery page shows.
     *
     * @return array<string, array<int, string>>
     */
    private function bucketVideoRules(bool $required = true): array
    {
        return [
            'bucket_video_ids' => [$required ? 'required' : 'nullable', 'array', 'min:1', 'max:50'],
            'bucket_video_ids.*' => ['integer', 'distinct', 'exists:bucket_videos,id'],
        ];
    }

    /**
     * Link the page to the chosen bucket videos, keeping the chosen order.
     *
     * @param  array<int, int|string>  $bucketVideoIds
     */
    private function syncBucketVideos(Page $page, array $bucketVideoIds): void
    {
        $page->bucketVideos()->sync(
            collect(array_values($bucketVideoIds))
                ->mapWithKeys(fn (int|string $id, int $position): array => [(int) $id => ['position' => $position]])
                ->all()
        );
    }

    /**
     * Whether a gallery page still shows its own uploaded videos instead of bucket videos.
     */
    private function hasLegacyGalleryUploads(Page $page): bool
    {
        return ! $page->usesVideoBucket()
            && (collect($page->videos ?? [])->filter()->isNotEmpty() || filled($page->video_path));
    }

    /**
     * Delete the page-owned video and thumbnail files of a gallery page that
     * now uses the video bucket, and clear the columns that pointed at them.
     */
    private function discardLegacyGalleryUploads(Page $page): void
    {
        $legacyPaths = collect($page->videos ?? [])
            ->push($page->video_path)
            ->merge($page->thumbnails ?? [])
            ->filter(fn ($path): bool => is_string($path) && $path !== '')
            ->unique()
            ->all();

        if ($legacyPaths === []) {
            return;
        }

        Storage::disk('public')->delete($legacyPaths);

        $page->forceFill([
            'video_path' => null,
            'videos' => null,
            'thumbnails' => null,
            'video_titles' => null,
        ])->save();
    }

    /**
     * Escaped display title for a gallery video, falling back to "Video N".
     */
    private function videoDisplayTitle(Page $page, int $index): string
    {
        $title = $page->galleryVideoTitles()[$index] ?? null;

        return e(is_string($title) && trim($title) !== '' ? $title : 'Video '.($index + 1));
    }

    /**
     * Validate and align uploaded thumbnail paths with the page's videos.
     *
     * @return array<int, string|null>|false|null false when invalid, null when absent
     */
    private function resolveThumbnailPaths(Request $request, int $videoCount): array|false|null
    {
        $raw = (string) $request->input('thumbnails', '');

        if (trim($raw) === '') {
            return null;
        }

        $thumbnails = json_decode($raw, true);

        if (! is_array($thumbnails)) {
            return false;
        }

        $resolved = [];

        for ($index = 0; $index < $videoCount; $index++) {
            $thumbnailPath = $thumbnails[$index] ?? null;

            if ($thumbnailPath === null || $thumbnailPath === '') {
                $resolved[$index] = null;

                continue;
            }

            if (! is_string($thumbnailPath)
                || ! preg_match('/^thumbnails\/[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$/', $thumbnailPath)
                || ! Storage::disk('public')->exists($thumbnailPath)) {
                return false;
            }

            $resolved[$index] = $thumbnailPath;
        }

        return $resolved;
    }

    /**
     * Resolve the video to use for a page from either a pre-uploaded
     * video_path (immediate upload) or a direct file upload (fallback).
     *
     * @return string|false|null false on corrupted upload, null when absent
     */
    private function resolveVideoPath(Request $request): string|false|null
    {
        if ($request->hasFile('video')) {
            $videoPath = $request->file('video')->store('videos', 'public');

            if (! $this->isStoredVideoIntact($videoPath)) {
                Storage::disk('public')->delete($videoPath);

                return false;
            }

            return $videoPath;
        }

        $videoPath = $request->input('video_path');

        if (is_string($videoPath) && $videoPath !== '') {
            return Storage::disk('public')->exists($videoPath) ? $videoPath : false;
        }

        return null;
    }

    /**
     * Verify the uploaded video was fully written to disk and is non-empty.
     */
    private function isStoredVideoIntact(string $videoPath): bool
    {
        $disk = Storage::disk('public');

        return $disk->exists($videoPath) && $disk->size($videoPath) > 0;
    }

    /**
     * Styles for the animated "waiting for PIN confirmation" panel shown while a payment is pending.
     *
     * @param  array{accent: string, text: string, muted: string, screen: string, track: string, success: string}  $colors
     */
    private function pinWaitingStyles(array $colors): string
    {
        return '.pin-wait,.pw-standalone{--pw-accent:'.$colors['accent'].';--pw-text:'.$colors['text'].';--pw-muted:'.$colors['muted'].';--pw-screen:'.$colors['screen'].';--pw-track:'.$colors['track'].';--pw-success:'.$colors['success'].';--pw-fail:'.$colors['fail'].'}'
            .'.pin-wait{display:flex;flex-direction:column;align-items:center;padding:10px 0 4px;color:var(--pw-text);text-align:center}'
            .'.pin-wait[hidden]{display:none!important}'
            .'.pin-wait-visual{position:relative;display:grid;place-items:center;width:124px;height:124px;margin-bottom:14px}'
            .'.pin-wait-ripple{position:absolute;inset:12px;border:2px solid var(--pw-accent);border-radius:50%;opacity:0;animation:pwRipple 2s ease-out infinite}'
            .'.pin-wait-ripple-late{animation-delay:1s}'
            .'.pin-wait-phone{position:relative;display:flex;align-items:center;justify-content:center;width:54px;height:90px;border:3px solid var(--pw-accent);border-radius:13px;background:var(--pw-screen);animation:pwBuzz 2.2s ease-in-out infinite}'
            .'.pin-wait-notch{position:absolute;top:6px;left:50%;width:16px;height:3px;border-radius:2px;background:var(--pw-accent);opacity:.6;transform:translateX(-50%)}'
            .'.pin-wait-dots{display:flex;gap:4px}'
            .'.pin-wait-dots i{width:7px;height:7px;border-radius:50%;background:var(--pw-muted);opacity:.35;animation:pwDot 1.6s ease-in-out infinite}'
            .'.pin-wait-dots i:nth-child(2){animation-delay:.2s}.pin-wait-dots i:nth-child(3){animation-delay:.4s}.pin-wait-dots i:nth-child(4){animation-delay:.6s}'
            .'.pin-wait .pin-wait-title{margin:0 0 6px;color:var(--pw-text);font-size:17px;font-weight:900;line-height:1.3}'
            .'.pin-wait .pin-wait-desc{max-width:300px;margin:0 0 14px;color:var(--pw-muted);font-size:13px;line-height:1.5}'
            .'.pin-wait .pin-wait-timer{margin-bottom:8px;color:var(--pw-muted);font-size:12px;font-weight:700}'
            .'.pin-wait .pin-wait-timer span{color:var(--pw-text);font-size:15px;font-weight:900;font-variant-numeric:tabular-nums}'
            .'.pin-wait-track{width:100%;max-width:280px;height:6px;overflow:hidden;border-radius:999px;background:var(--pw-track)}'
            .'.pin-wait-bar{display:block;width:100%;height:100%;border-radius:inherit;background:var(--pw-accent);transition:width 1s linear}'
            .'.pin-wait-retry{display:none;align-items:center;justify-content:center;gap:8px;min-width:180px;min-height:46px;margin-top:4px;padding:0 22px;border:0;border-radius:12px;background:var(--pw-fail);color:#fff;font:inherit;font-size:14px;font-weight:800;cursor:pointer}'
            .'.pin-wait.is-success .pin-wait-phone,.pin-wait.is-success .pin-wait-ripple,.pin-wait.is-failed .pin-wait-phone,.pin-wait.is-failed .pin-wait-ripple{display:none}'
            .'.pin-wait.is-success .pin-wait-timer,.pin-wait.is-success .pin-wait-track,.pin-wait.is-failed .pin-wait-timer,.pin-wait.is-failed .pin-wait-track{display:none}'
            .'.pin-wait.is-success .pw-result-wrap-success,.pin-wait.is-failed .pw-result-wrap-failed{display:block}'
            .'.pin-wait.is-failed .pin-wait-retry{display:inline-flex}'
            .'.pw-result-wrap{position:relative;display:none;width:96px;height:96px}'
            .'.pw-standalone .pw-result-wrap{display:block;margin:0 auto 14px}'
            .'.pw-result-wrap::before{content:"";position:absolute;inset:0;border-radius:50%;background:currentColor;opacity:.14;animation:pwHalo .45s cubic-bezier(.2,1.4,.4,1) both}'
            .'.pw-result-wrap-success{color:var(--pw-success)}'
            .'.pw-result-wrap-failed{color:var(--pw-fail);animation:pwShake .5s ease-in-out .95s both}'
            .'.pw-result{position:relative;width:96px;height:96px;fill:none;stroke:currentColor;stroke-linecap:round;stroke-linejoin:round;animation:pwPop .45s cubic-bezier(.2,1.4,.4,1) both}'
            .'.pw-result-circle{stroke-width:3;stroke-dasharray:151;stroke-dashoffset:151;animation:pwDraw .6s ease-out .1s forwards}'
            .'.pw-result-mark{stroke-width:4;stroke-dasharray:48;stroke-dashoffset:48;animation:pwDraw .4s ease-out .6s forwards}'
            .'.pw-burst i{position:absolute;top:50%;left:50%;width:7px;height:7px;border-radius:50%;background:currentColor;opacity:0;animation:pwBurst .75s ease-out .85s forwards}'
            .'.pw-burst i:nth-child(even){width:5px;height:5px;background:var(--pw-accent)}'
            .'@keyframes pwRipple{0%{opacity:.75;transform:scale(.6)}100%{opacity:0;transform:scale(1.3)}}'
            .'@keyframes pwBuzz{0%,68%,100%{transform:rotate(0)}72%{transform:rotate(-7deg)}76%{transform:rotate(7deg)}80%{transform:rotate(-5deg)}84%{transform:rotate(5deg)}88%{transform:rotate(0)}}'
            .'@keyframes pwDot{0%,100%{opacity:.35;transform:scale(1)}30%{opacity:1;transform:scale(1.3);background:var(--pw-accent)}}'
            .'@keyframes pwPop{0%{opacity:0;transform:scale(.4)}100%{opacity:1;transform:scale(1)}}'
            .'@keyframes pwDraw{to{stroke-dashoffset:0}}'
            .'@keyframes pwHalo{0%{opacity:0;transform:scale(.4)}100%{opacity:.14;transform:scale(1)}}'
            .'@keyframes pwShake{0%,100%{transform:translateX(0)}20%,60%{transform:translateX(-8px)}40%,80%{transform:translateX(8px)}}'
            .'@keyframes pwBurst{0%{opacity:1;transform:translate(-50%,-50%) rotate(var(--a)) translateY(0)}100%{opacity:0;transform:translate(-50%,-50%) rotate(var(--a)) translateY(-64px)}}'
            .'@media (prefers-reduced-motion:reduce){.pin-wait *,.pw-standalone *{animation:none!important}.pw-result-circle,.pw-result-mark{stroke-dashoffset:0}}';
    }

    /**
     * Animated success (check) or failure (cross) mark.
     */
    private function paymentResultMark(string $type): string
    {
        if ($type === 'success') {
            $burst = '';
            foreach ([0, 45, 90, 135, 180, 225, 270, 315] as $angle) {
                $burst .= '<i style="--a:'.$angle.'deg"></i>';
            }

            return '<div class="pw-result-wrap pw-result-wrap-success" aria-hidden="true">'
                .'<span class="pw-burst">'.$burst.'</span>'
                .'<svg class="pw-result" viewBox="0 0 52 52"><circle class="pw-result-circle" cx="26" cy="26" r="24"/><path class="pw-result-mark" d="M15 27l7 7 15-15"/></svg>'
                .'</div>';
        }

        return '<div class="pw-result-wrap pw-result-wrap-failed" aria-hidden="true">'
            .'<svg class="pw-result" viewBox="0 0 52 52"><circle class="pw-result-circle" cx="26" cy="26" r="24"/><path class="pw-result-mark" d="M18 18l16 16M34 18L18 34"/></svg>'
            .'</div>';
    }

    /**
     * Markup for the animated "waiting for PIN confirmation" panel.
     */
    private function pinWaitingMarkup(string $containerId, string $timerId, string $barId, bool $hidden = true): string
    {
        return '<div class="pin-wait" id="'.$containerId.'"'.($hidden ? ' hidden' : '').' role="status" aria-live="polite">'
            .'<div class="pin-wait-visual" aria-hidden="true">'
            .'<span class="pin-wait-ripple"></span><span class="pin-wait-ripple pin-wait-ripple-late"></span>'
            .'<div class="pin-wait-phone"><span class="pin-wait-notch"></span>'
            .'<span class="pin-wait-dots"><i></i><i></i><i></i><i></i></span></div>'
            .$this->paymentResultMark('success')
            .$this->paymentResultMark('failed')
            .'</div>'
            .'<p class="pin-wait-title" data-pin-title>Tunasubiri uthibitisho wa PIN</p>'
            .'<p class="pin-wait-desc" data-pin-desc>Angalia simu yako na uweke PIN ili kukamilisha malipo.</p>'
            .'<div class="pin-wait-timer"><span id="'.$timerId.'">120</span> sekunde zimebaki</div>'
            .'<div class="pin-wait-track"><span class="pin-wait-bar" id="'.$barId.'"></span></div>'
            .'<button type="button" class="pin-wait-retry" data-pin-retry>Jaribu tena</button>'
            .'</div>';
    }

    /**
     * Client helpers that drive the PIN waiting panel's countdown and success state.
     */
    private function pinWaitingScript(): string
    {
        return <<<'JS'
    function setPinWaitSeconds(timerElement, barElement, seconds, totalSeconds) {
        if (timerElement) {
            timerElement.textContent = seconds;
        }
        if (barElement) {
            barElement.style.width = Math.max(0, Math.min(100, (seconds / totalSeconds) * 100)) + '%';
        }
    }

    function setPinWaitSuccess(container) {
        if (!container) return;
        container.classList.add('is-success');
        container.querySelector('[data-pin-title]').textContent = 'Malipo yamekamilika!';
        container.querySelector('[data-pin-desc]').textContent = 'Asante. Unaelekezwa kwenye maudhui kamili...';
    }

    function setPinWaitFailed(container, message) {
        if (!container) return;
        container.classList.remove('is-success');
        container.classList.add('is-failed');
        container.querySelector('[data-pin-title]').textContent = 'Malipo hayakufaulu';
        container.querySelector('[data-pin-desc]').textContent = message || 'Tafadhali jaribu tena.';
    }

    function resetPinWait(container) {
        if (!container) return;
        container.classList.remove('is-success', 'is-failed');
        container.querySelector('[data-pin-title]').textContent = 'Tunasubiri uthibitisho wa PIN';
        container.querySelector('[data-pin-desc]').textContent = 'Angalia simu yako na uweke PIN ili kukamilisha malipo.';
    }
JS;
    }

    /**
     * Redirect for regular form posts, JSON payload for XHR uploads.
     *
     * @return JsonResponse|RedirectResponse
     */
    private function successResponse(Request $request, string $message, Page $page)
    {
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => [
                    'id' => $page->id,
                    'slug' => $page->slug,
                    'video_path' => $page->video_path,
                    'redirect' => route('pages.index'),
                ],
            ]);
        }

        return redirect('/pages')->with('success', $message);
    }

    /**
     * Redirect back with an error for regular form posts, JSON error for XHR uploads.
     *
     * @return JsonResponse|RedirectResponse
     */
    private function failureResponse(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
            ], 422);
        }

        return redirect()
            ->back()
            ->withInput()
            ->withErrors(['video' => $message]);
    }
}
