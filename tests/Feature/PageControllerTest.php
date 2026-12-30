<?php

namespace Tests\Feature;

use App\Models\BucketVideo;
use App\Models\Page;
use App\Models\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Minimal MP4 payload whose ftyp header is detected as video/mp4.
     */
    private function fakeMp4Content(int $kilobytes = 32): string
    {
        return pack('N', 24).'ftypisom'.pack('N', 0).'isom'.str_repeat('A', 1024 * $kilobytes);
    }

    private function fakeMp4Upload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('video.mp4', $this->fakeMp4Content());
    }

    private function fakePngUpload(string $name = 'thumb.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lYQ5SAAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    /**
     * Store real (fake-disk) files for bucket videos named "Clip 1", "Clip 2", ...
     *
     * @return array<int, BucketVideo>
     */
    private function createBucketVideos(int $count): array
    {
        return collect(range(1, $count))->map(function (int $number): BucketVideo {
            $videoPath = "bucket-videos/clip-{$number}.mp4";
            $thumbnailPath = "bucket-thumbnails/clip-{$number}.png";
            Storage::disk('public')->put($videoPath, $this->fakeMp4Content());
            Storage::disk('public')->put($thumbnailPath, $this->fakePngUpload()->getContent());

            return BucketVideo::factory()->create([
                'name' => "Clip {$number}",
                'video_path' => $videoPath,
                'thumbnail_path' => $thumbnailPath,
            ]);
        })->all();
    }

    public function test_admin_can_create_page_with_template4(): void
    {
        PaymentGateway::create([
            'name' => 'fastlipa',
            'display_name' => 'FastLipa',
            'api_key' => 'fastlipa-test-token',
            'base_url' => 'https://api.fastlipa.com/api',
            'is_active' => true,
            'description' => 'FastLipa',
        ]);

        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'WhatsApp Group Page',
            'template' => 'template4',
            'price' => 2000,
            'payment_gateway' => 'fastlipa',
            'is_active' => true,
        ]);

        $response->assertRedirect('/pages');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pages', [
            'title' => 'WhatsApp Group Page',
            'template' => 'template4',
            'price' => 2000,
            'payment_gateway' => 'fastlipa',
            'is_active' => true,
        ]);
    }

    public function test_public_template4_page_is_served(): void
    {
        PaymentGateway::create([
            'name' => 'fastlipa',
            'display_name' => 'FastLipa',
            'api_key' => 'fastlipa-test-token',
            'base_url' => 'https://api.fastlipa.com/api',
            'is_active' => true,
            'description' => 'FastLipa',
        ]);

        $page = Page::create([
            'title' => 'WhatsApp Group Page',
            'slug' => 'whatsapp-group-page',
            'template' => 'template4',
            'price' => 2000,
            'payment_gateway' => 'fastlipa',
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $response->assertSee('WhatsApp Group');
        $response->assertSee('/template-assets/template4/css/page2.css');
        $response->assertSee('/template-assets/template4/js/chat.js');
        $response->assertSee('window.pageId = '.$page->id);
        $response->assertSee('window.pagePrice = 2000');
        $response->assertSee('/api/payments/create-order');
        $response->assertSee('/api/payments/check-status');
    }

    public function test_inactive_template4_page_returns_404(): void
    {
        $page = Page::create([
            'title' => 'Inactive WhatsApp Page',
            'slug' => 'inactive-whatsapp-page',
            'template' => 'template4',
            'price' => 2000,
            'payment_gateway' => 'fastlipa',
            'is_active' => false,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertNotFound();
    }

    public function test_custom_page_uses_configured_payment_delay_before_showing_modal(): void
    {
        $page = Page::create([
            'title' => 'Custom Video Page',
            'slug' => 'custom-video-page',
            'template' => 'custom',
            'price' => 1000,
            'payment_delay' => 10,
            'video_path' => 'videos/test.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('/api/page-videos/'.$page->slug.'/stream');
        $response->assertSee('setTimeout(function()', false);
        $response->assertSee('openPaymentModal();', false);
        $response->assertSee('}, 10000);', false);
    }

    public function test_custom_page_defaults_to_four_second_delay_when_unset(): void
    {
        $page = Page::create([
            'title' => 'Custom Video Page Two',
            'slug' => 'custom-video-page-two',
            'template' => 'custom',
            'price' => 1000,
            'video_path' => 'videos/test2.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('4000);', false);
    }

    public function test_admin_can_upload_custom_page_video_via_xhr_and_get_json_response(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Custom Video Upload Page',
            'template' => 'custom',
            'price' => 1000,
            'is_active' => true,
            'video' => $this->fakeMp4Upload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $response->assertJsonPath('data.slug', 'custom-video-upload-page');
        $response->assertJsonPath('data.redirect', route('pages.index'));

        $page = Page::where('slug', 'custom-video-upload-page')->firstOrFail();

        $this->assertNotNull($page->video_path);
        Storage::disk('public')->assertExists($page->video_path);
    }

    public function test_xhr_upload_with_invalid_video_type_returns_json_validation_errors(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Bad Video Page',
            'template' => 'custom',
            'price' => 1000,
            'video' => UploadedFile::fake()->createWithContent('video.txt', str_repeat('A', 1024)),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('video');
        $this->assertDatabaseMissing('pages', ['title' => 'Bad Video Page']);
    }

    public function test_upload_video_endpoint_returns_stored_path(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages/upload-video', [
            'video' => $this->fakeMp4Upload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $videoPath = $response->json('data.video_path');

        $this->assertIsString($videoPath);
        $this->assertStringStartsWith('videos/', $videoPath);
        Storage::disk('public')->assertExists($videoPath);
    }

    public function test_upload_video_endpoint_rejects_unsupported_file(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages/upload-video', [
            'video' => UploadedFile::fake()->createWithContent('notes.txt', str_repeat('A', 1024)),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('video');
    }

    public function test_admin_can_create_custom_page_with_pre_uploaded_video_path(): void
    {
        Storage::fake('public');
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Pre Uploaded Video Page',
            'template' => 'custom',
            'price' => 1000,
            'is_active' => true,
            'video_path' => $videoPath,
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('pages', [
            'slug' => 'pre-uploaded-video-page',
            'video_path' => $videoPath,
        ]);
    }

    public function test_custom_page_rejects_non_existent_video_path(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Missing Video Path Page',
            'template' => 'custom',
            'price' => 1000,
            'is_active' => true,
            'video_path' => 'videos/does-not-exist.mp4',
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseMissing('pages', ['title' => 'Missing Video Path Page']);
    }

    public function test_custom_page_video_streams_with_correct_content_type(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/stream-test.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Stream Test Page',
            'slug' => 'stream-test-page',
            'template' => 'custom',
            'price' => 1000,
            'video_path' => 'videos/stream-test.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/api/page-videos/'.$page->slug.'/stream');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'video/mp4');
        $response->assertHeader('Cache-Control', 'max-age=3600, public');
    }

    public function test_custom_page_video_stream_supports_range_requests(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/range-test.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Range Test Page',
            'slug' => 'range-test-page',
            'template' => 'custom',
            'price' => 1000,
            'video_path' => 'videos/range-test.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/api/page-videos/'.$page->slug.'/stream', [
            'Range' => 'bytes=0-99',
        ]);

        $response->assertStatus(206);
        $response->assertHeader('Content-Type', 'video/mp4');
        $response->assertHeader('Content-Range', 'bytes 0-99/'.strlen($this->fakeMp4Content()));
    }

    public function test_custom_page_video_stream_returns_404_for_inactive_page(): void
    {
        $page = Page::create([
            'title' => 'Inactive Stream Page',
            'slug' => 'inactive-stream-page',
            'template' => 'custom',
            'price' => 1000,
            'video_path' => 'videos/missing.mp4',
            'is_active' => false,
        ]);

        $response = $this->get('/api/page-videos/'.$page->slug.'/stream');

        $response->assertNotFound();
    }

    public function test_custom_page_video_stream_returns_404_when_file_missing(): void
    {
        Storage::fake('public');

        $page = Page::create([
            'title' => 'Missing File Page',
            'slug' => 'missing-file-page',
            'template' => 'custom',
            'price' => 1000,
            'video_path' => 'videos/gone.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/api/page-videos/'.$page->slug.'/stream');

        $response->assertNotFound();
    }

    public function test_admin_can_replace_custom_page_video_via_xhr_and_get_json_response(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/old.mp4', $this->fakeMp4Content(8));

        $page = Page::create([
            'title' => 'Replace Video Page',
            'slug' => 'replace-video-page',
            'template' => 'custom',
            'price' => 1000,
            'video_path' => 'videos/old.mp4',
            'is_active' => true,
        ]);

        session(['admin_authenticated' => true]);

        $response = $this->put('/pages/'.$page->slug, [
            'title' => 'Replace Video Page',
            'price' => 1500,
            'is_active' => true,
            'video' => $this->fakeMp4Upload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $page->refresh();

        $this->assertNotSame('videos/old.mp4', $page->video_path);
        Storage::disk('public')->assertExists($page->video_path);
        Storage::disk('public')->assertMissing('videos/old.mp4');
    }

    public function test_admin_can_create_tiktok_live_page_with_video_and_account_name(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'TikTok Live Page',
            'template' => 'template5',
            'account_name' => '@juma_live',
            'price' => 1500,
            'payment_gateway' => 'sonicpesa',
            'is_active' => true,
            'video' => $this->fakeMp4Upload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $response->assertJsonPath('data.slug', 'tiktok-live-page');

        $this->assertDatabaseHas('pages', [
            'slug' => 'tiktok-live-page',
            'template' => 'template5',
            'account_name' => '@juma_live',
        ]);

        $page = Page::where('slug', 'tiktok-live-page')->firstOrFail();
        $this->assertNotNull($page->video_path);
        Storage::disk('public')->assertExists($page->video_path);
    }

    public function test_tiktok_live_page_requires_account_name(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'TikTok No Account Page',
            'template' => 'template5',
            'price' => 1500,
            'is_active' => true,
            'video' => $this->fakeMp4Upload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('account_name');
        $this->assertDatabaseMissing('pages', ['title' => 'TikTok No Account Page']);
    }

    public function test_public_tiktok_live_page_is_served_with_account_name_and_live_ui(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/tiktok-live.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'TikTok Live Page',
            'slug' => 'tiktok-live-page',
            'template' => 'template5',
            'account_name' => '@juma_live',
            'price' => 1500,
            'payment_delay' => 6,
            'video_path' => 'videos/tiktok-live.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $response->assertSee('/api/page-videos/'.$page->slug.'/stream');
        $response->assertSee('@juma_live');
        $response->assertSee('LIVE');
        $response->assertSee('host-chip');
        $response->assertSee('viewerCount');
        $response->assertSee('joinStack');
        $response->assertSee('likeCount');
        $response->assertSee('openPaymentModal();', false);
        $response->assertSee('}, 6000);', false);
    }

    public function test_tiktok_live_page_defaults_account_name_to_page_title(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/tiktok-live-2.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Default Account Live',
            'slug' => 'default-account-live',
            'template' => 'template5',
            'price' => 1000,
            'video_path' => 'videos/tiktok-live-2.mp4',
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('Default Account Live');
    }

    public function test_admin_can_update_tiktok_live_account_name(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/tiktok-edit.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Edit TikTok Live',
            'slug' => 'edit-tiktok-live',
            'template' => 'template5',
            'account_name' => '@old_name',
            'price' => 1000,
            'video_path' => 'videos/tiktok-edit.mp4',
            'is_active' => true,
        ]);

        session(['admin_authenticated' => true]);

        $response = $this->put('/pages/'.$page->slug, [
            'title' => 'Edit TikTok Live',
            'account_name' => '@new_name',
            'price' => 1200,
            'is_active' => true,
            'video_path' => 'videos/tiktok-edit.mp4',
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('pages', [
            'slug' => 'edit-tiktok-live',
            'account_name' => '@new_name',
        ]);
    }

    public function test_templates_index_renders_template5(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->get('/templates');

        $response->assertOk();
        $response->assertSee('template5');
        $response->assertSee('/images/tiktoklive.png');
    }

    public function test_create_page_renders_tiktok_card_and_account_field(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->get('/pages/create');

        $response->assertOk();
        $response->assertSee('TikTok Live Template');
        $response->assertSee('account_name');
        $response->assertSee('accountNameSection');
    }

    public function test_templates_index_renders_template6(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->get('/templates');

        $response->assertOk();
        $response->assertSee('template6');
        $response->assertSee('/images/reel.png');
    }

    public function test_create_page_renders_reel_card(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->get('/pages/create');

        $response->assertOk();
        $response->assertSee('Reel Template');
    }

    public function test_admin_can_create_reel_page_with_video(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Reel Page',
            'template' => 'template6',
            'price' => 1500,
            'payment_gateway' => 'sonicpesa',
            'is_active' => true,
            'video' => $this->fakeMp4Upload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $response->assertJsonPath('data.slug', 'reel-page');

        $this->assertDatabaseHas('pages', [
            'slug' => 'reel-page',
            'template' => 'template6',
        ]);

        $page = Page::where('slug', 'reel-page')->firstOrFail();
        $this->assertNotNull($page->video_path);
        Storage::disk('public')->assertExists($page->video_path);
    }

    public function test_reel_page_requires_video(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Reel No Video Page',
            'template' => 'template6',
            'price' => 1500,
            'is_active' => true,
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('video_path');
        $this->assertDatabaseMissing('pages', ['title' => 'Reel No Video Page']);
    }

    public function test_public_reel_page_is_served_with_payment_sheet(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/reel.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Reel Page',
            'slug' => 'reel-page',
            'template' => 'template6',
            'price' => 1000,
            'payment_delay' => 6,
            'video_path' => 'videos/reel.mp4',
            'videos' => ['videos/reel.mp4'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $response->assertSee('/api/page-videos/'.$page->slug.'/stream');
        $response->assertSee('slide-video');
        $response->assertSee('sheetWrap');
        $response->assertSee('WEKA NAMBA YA SIMU KULIPIA');
        $response->assertSee('/api/payments/create-order');
        $response->assertSee('/api/payments/check-status');
        $response->assertSee('openSheet();', false);
        $response->assertSee('}, 6000);', false);
        $response->assertSee('autoplay');
        $response->assertSee('resetAutoTimer');
        $response->assertDontSee('reel-dot');
    }

    public function test_admin_can_create_reel_page_with_multiple_videos(): void
    {
        Storage::fake('public');
        $firstPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        $secondPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Multi Video Reel',
            'template' => 'template6',
            'price' => 1500,
            'is_active' => true,
            'video_paths' => json_encode([$firstPath, $secondPath]),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('pages', [
            'slug' => 'multi-video-reel',
            'template' => 'template6',
        ]);

        $page = Page::where('slug', 'multi-video-reel')->firstOrFail();

        $this->assertSame([$firstPath, $secondPath], $page->videos);
    }

    public function test_reel_page_renders_one_slide_per_video(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/slide-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('videos/slide-b.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Slider Reel',
            'slug' => 'slider-reel',
            'template' => 'template6',
            'price' => 1000,
            'video_path' => 'videos/slide-a.mp4',
            'videos' => ['videos/slide-a.mp4', 'videos/slide-b.mp4'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('index=1');
        $response->assertDontSee('reel-dot');
        $response->assertSee('autoplay');
    }

    public function test_reel_stream_supports_video_index(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/slide-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('videos/slide-b.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Indexed Stream',
            'slug' => 'indexed-stream',
            'template' => 'template6',
            'price' => 1000,
            'video_path' => 'videos/slide-a.mp4',
            'videos' => ['videos/slide-a.mp4', 'videos/slide-b.mp4'],
            'is_active' => true,
        ]);

        $response = $this->get('/api/page-videos/'.$page->slug.'/stream?index=1');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_templates_index_renders_bongoconnection(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->get('/templates');

        $response->assertOk();
        $response->assertSee('BongoConnection');
        $response->assertSee('/images/bongoconnection.svg');
        $response->assertSee('template=template7', false);
    }

    public function test_create_page_renders_bongoconnection_card(): void
    {
        Storage::fake('public');
        $this->createBucketVideos(1);
        session(['admin_authenticated' => true]);

        $response = $this->get('/pages/create');

        $response->assertOk();
        $response->assertSee('BongoConnection');
        $response->assertSee('value="template7"', false);
        $response->assertSee('data-bucket-picker', false);
        $response->assertSee("input.name = 'bucket_video_ids[]'", false);
        $response->assertSee('data-name="Clip 1"', false);
        $response->assertDontSee('bongoVideoCount', false);
        $response->assertDontSee('data-bongo-progress-bar', false);
    }

    public function test_admin_can_create_bongoconnection_page_with_bucket_video(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'BongoConnection Page',
            'template' => 'template7',
            'price' => 1000,
            'payment_gateway' => 'sonicpesa',
            'is_active' => true,
            'bucket_video_ids' => [$bucketVideo->id],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');
        $response->assertJsonPath('data.slug', 'bongoconnection-page');

        $page = Page::where('slug', 'bongoconnection-page')->firstOrFail();
        $this->assertSame([$bucketVideo->id], $page->bucketVideos->pluck('id')->all());
        $this->assertNull($page->video_path);
        $this->assertNull($page->videos);
        $this->assertNull($page->thumbnails);
    }

    public function test_bongoconnection_page_rejects_unknown_bucket_video(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'BongoConnection Unknown Video',
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
            'bucket_video_ids' => [999],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('bucket_video_ids.0');
        $this->assertDatabaseMissing('pages', ['title' => 'BongoConnection Unknown Video']);
    }

    public function test_bongoconnection_page_requires_video(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'BongoConnection No Video',
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('bucket_video_ids');
        $this->assertDatabaseMissing('pages', ['title' => 'BongoConnection No Video']);
    }

    public function test_admin_can_create_bongoconnection_page_with_multiple_videos_in_chosen_order(): void
    {
        Storage::fake('public');
        [$first, $second, $third] = $this->createBucketVideos(3);
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Multi Video BongoConnection',
            'template' => 'template7',
            'price' => 1500,
            'is_active' => true,
            'bucket_video_ids' => [$third->id, $first->id, $second->id],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $page = Page::where('slug', 'multi-video-bongoconnection')->firstOrFail();

        $this->assertSame([$third->id, $first->id, $second->id], $page->bucketVideos->pluck('id')->all());
        $this->assertSame([$third->video_path, $first->video_path, $second->video_path], $page->galleryVideoPaths());
        $this->assertSame([$third->thumbnail_path, $first->thumbnail_path, $second->thumbnail_path], $page->galleryThumbnailPaths());
    }

    public function test_public_bongoconnection_page_renders_gallery_and_payment_sheet(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/gallery-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('videos/gallery-b.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'BongoConnection Gallery',
            'slug' => 'bongoconnection-gallery',
            'template' => 'template7',
            'price' => 1000,
            'payment_delay' => 6,
            'video_path' => 'videos/gallery-a.mp4',
            'videos' => ['videos/gallery-a.mp4', 'videos/gallery-b.mp4'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $response->assertSee('BongoConnection Gallery');
        $response->assertSee('/api/page-videos/'.$page->slug.'/stream?index=0', false);
        $response->assertSee('/api/page-videos/'.$page->slug.'/stream?index=1', false);
        $response->assertSee('video-grid');
        $response->assertSee('Pata Uhuru Kamili!');
        $response->assertSee('LIPA SASA');
        $response->assertSee('/api/payments/create-order');
        $response->assertSee('/api/payments/check-status');
        $response->assertSee('openSheet();', false);
        $response->assertSee('var previewMilliseconds = 6000;', false);
        $response->assertSee('<button type="button" class="floating-whatsapp" data-open-payment onclick="openSheet()"', false);
        $response->assertSee('Jiunge WhatsApp', false);
        $response->assertDontSee('https://whatsapp.com/channel/', false);
        $response->assertDontSee('Inacheza kwa sekunde 3', false);
        $response->assertSee('Tafuta videos hapa');
    }

    public function test_edit_page_shows_bucket_picker_with_current_selection(): void
    {
        Storage::fake('public');
        [$first, $second] = $this->createBucketVideos(2);
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Edit BongoConnection',
            'slug' => 'edit-bongoconnection',
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
        ]);
        $page->bucketVideos()->attach([$second->id => ['position' => 0], $first->id => ['position' => 1]]);

        $response = $this->get('/pages/'.$page->slug.'/edit');

        $response->assertOk();
        $response->assertSee('BongoConnection');
        $response->assertSee('data-bucket-picker', false);
        $response->assertSee("data-selected='[".$second->id.','.$first->id."]'", false);
        $response->assertSee('data-name="Clip 1"', false);
        $response->assertSee('data-name="Clip 2"', false);
        $response->assertSee('data-legacy="false"', false);
        $response->assertDontSee('bongoVideoCount', false);
        $response->assertDontSee('✓ Video currently uploaded', false);
    }

    public function test_upload_thumbnail_endpoint_returns_stored_path(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages/upload-thumbnail', [
            'thumbnail' => $this->fakePngUpload(),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'success');

        $thumbnailPath = $response->json('data.thumbnail_path');

        $this->assertIsString($thumbnailPath);
        $this->assertStringStartsWith('thumbnails/', $thumbnailPath);
        Storage::disk('public')->assertExists($thumbnailPath);
    }

    public function test_public_bongoconnection_page_serves_bucket_videos_and_thumbnails(): void
    {
        Storage::fake('public');
        [$first, $second] = $this->createBucketVideos(2);

        $page = Page::create([
            'title' => 'Bucket Gallery',
            'slug' => 'bucket-gallery',
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
        ]);
        $page->bucketVideos()->attach([$second->id => ['position' => 0], $first->id => ['position' => 1]]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('<img class="thumb-img" src="/api/page-thumbnails/'.$page->slug.'/0"', false);
        $response->assertSee('<img class="thumb-img" src="/api/page-thumbnails/'.$page->slug.'/1"', false);
        $response->assertSee('/api/page-videos/'.$page->slug.'/stream?index=1', false);
        $response->assertSee('data-title="Clip 2"', false);
        $response->assertSee('data-title="Clip 1"', false);

        $this->get('/api/page-thumbnails/'.$page->slug.'/0')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_bongoconnection_page_rejects_missing_thumbnail_path(): void
    {
        Storage::fake('public');
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'BongoConnection Bad Thumbnail',
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
            'video_paths' => json_encode([$videoPath]),
            'thumbnails' => json_encode(['thumbnails/missing.png']),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertUnprocessable();
        $this->assertDatabaseMissing('pages', ['title' => 'BongoConnection Bad Thumbnail']);
    }

    public function test_public_bongoconnection_page_uses_thumbnails_and_plays_three_second_preview(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/preview-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('thumbnails/preview-a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lYQ5SAAAAABJRU5ErkJggg=='));

        $page = Page::create([
            'title' => 'Preview Gallery',
            'slug' => 'preview-gallery',
            'template' => 'template7',
            'price' => 1000,
            'video_path' => 'videos/preview-a.mp4',
            'videos' => ['videos/preview-a.mp4'],
            'thumbnails' => ['thumbnails/preview-a.png'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('<img class="thumb-img" src="/api/page-thumbnails/'.$page->slug.'/0"', false);
        $response->assertDontSee('<video class="thumb-video"', false);
        $response->assertDontSee('id="previewOverlay"', false);
        $response->assertSee('startPreview', false);
        $response->assertSee("player.className = 'inline-player'", false);
        $response->assertSee("player.addEventListener('playing'", false);
        $response->assertSee('var previewMilliseconds = 3000;', false);
        $response->assertSee('finishPreview', false);
        $response->assertDontSee('<span class="preview-label">PREVIEW</span>', false);
        $response->assertSee('class="pin-wait"', false);
        $response->assertSee('Tunasubiri uthibitisho wa PIN', false);
        $response->assertSee('setPinWaitSeconds(', false);
        $response->assertSee('@keyframes pwRipple', false);
        $response->assertSee('pw-result-wrap-success', false);
        $response->assertSee('pw-result-wrap-failed', false);
        $response->assertSee('@keyframes pwShake', false);
    }

    public function test_public_bongoconnection_page_falls_back_to_video_frame_without_thumbnail(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/no-thumb.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'No Thumb Gallery',
            'slug' => 'no-thumb-gallery',
            'template' => 'template7',
            'price' => 1000,
            'video_path' => 'videos/no-thumb.mp4',
            'videos' => ['videos/no-thumb.mp4'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('<video class="thumb-video" src="/api/page-videos/'.$page->slug.'/stream?index=0#t=0.1"', false);
        $response->assertDontSee('<img class="thumb-img"', false);
    }

    public function test_thumbnail_stream_serves_uploaded_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('thumbnails/stream.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lYQ5SAAAAABJRU5ErkJggg=='));

        $page = Page::create([
            'title' => 'Thumbnail Stream',
            'slug' => 'thumbnail-stream',
            'template' => 'template7',
            'price' => 1000,
            'video_path' => 'videos/a.mp4',
            'videos' => ['videos/a.mp4'],
            'thumbnails' => ['thumbnails/stream.png'],
            'is_active' => true,
        ]);

        $response = $this->get('/api/page-thumbnails/'.$page->slug.'/0');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
    }

    public function test_edit_page_renders_thumbnails_container(): void
    {
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Edit Thumbnails',
            'slug' => 'edit-thumbnails',
            'template' => 'template7',
            'price' => 1000,
            'video_path' => 'videos/a.mp4',
            'videos' => ['videos/a.mp4'],
            'thumbnails' => ['thumbnails/a.png'],
            'is_active' => true,
        ]);

        $response = $this->get('/pages/'.$page->slug.'/edit');

        $response->assertOk();
        $response->assertSee('thumbnailsContainer', false);
        $response->assertSee('upload-thumbnail', false);
        $response->assertSee('videoList', false);
    }

    public function test_create_page_renders_template8_bucket_picker(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $response = $this->get('/pages/create');

        $response->assertOk();
        $response->assertSee('value="template8"', false);
        $response->assertSee('data-bucket-picker', false);
        $response->assertSee('The video bucket is empty.');
        $response->assertSee(route('video-bucket.index'), false);
    }

    public function test_pages_share_bucket_videos_without_storing_new_files(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        $filesBefore = Storage::disk('public')->allFiles();
        session(['admin_authenticated' => true]);

        foreach (['Video Zetu', 'Kiganja Gallery'] as $index => $title) {
            $this->post('/pages', [
                'title' => $title,
                'template' => $index === 0 ? 'template8' : 'template9',
                'price' => 1000,
                'is_active' => true,
                'bucket_video_ids' => [$bucketVideo->id],
            ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        }

        $this->assertSame($filesBefore, Storage::disk('public')->allFiles());
        $this->assertSame(2, $bucketVideo->pages()->count());

        foreach (Page::all() as $page) {
            $this->assertSame([$bucketVideo->video_path], $page->galleryVideoPaths());
        }
    }

    public function test_template8_page_rejects_duplicate_bucket_videos(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Template Eight Duplicate Video',
            'template' => 'template8',
            'price' => 1000,
            'is_active' => true,
            'bucket_video_ids' => [$bucketVideo->id, $bucketVideo->id],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('bucket_video_ids.0');
        $this->assertDatabaseMissing('pages', ['title' => 'Template Eight Duplicate Video']);
    }

    public function test_public_template8_page_renders_gallery_and_payment_modal(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/zetu-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('thumbnails/zetu-a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lYQ5SAAAAABJRU5ErkJggg=='));

        $page = Page::create([
            'title' => 'Video Zetu Gallery',
            'slug' => 'video-zetu-gallery',
            'template' => 'template8',
            'price' => 1000,
            'video_path' => 'videos/zetu-a.mp4',
            'videos' => ['videos/zetu-a.mp4'],
            'thumbnails' => ['thumbnails/zetu-a.png'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('Video Zetu Gallery');
        $response->assertSee('TAZAMA VIDEO UIPENDAYO.');
        $response->assertSee('USIBAKI NYUMA! LIPIA TSH 1,000/=');
        $response->assertSee('/api/page-thumbnails/'.$page->slug.'/0', false);
        $response->assertSee('/api/payments/create-order', false);
        $response->assertSee('/api/payments/check-status', false);
        $response->assertSee('openPaymentModal', false);
        $response->assertSee('startPreview', false);
        $response->assertSee('previewOverlay', false);
        $response->assertSee('previewVideo', false);
        $response->assertSee('}, 3000);', false);
        $response->assertDontSee('<span class="preview-label">PREVIEW</span>', false);
        $response->assertSee('<button type="button" class="whatsapp-badge" data-open-payment', false);
        $response->assertDontSee('https://whatsapp.com/channel/0029VbCjxuWBfxoDeaqtPd1e', false);
        $response->assertSee('window.location.href = await resolveUhondoAccessUrl(', false);
        $response->assertSee('Jiunge WhatsApp', false);
        $response->assertSee('Pata namba za wachumba mikoa yote', false);
        $response->assertSee('id="featureButton"', false);
        $response->assertSee('id="videoSearch"', false);
        $response->assertSee('Tafuta video...', false);
        $response->assertSee('class="duration-pill"', false);
        $response->assertSee('class="play-disc play-disc-lg"', false);
        $response->assertSee('uchingu.site/images_pay/TZ.png', false);
        $response->assertSee('class="pin-wait"', false);
        $response->assertSee('Tunasubiri uthibitisho wa PIN', false);
        $response->assertSee('setPinWaitSeconds(', false);
        $response->assertSee('@keyframes pwRipple', false);
        $response->assertSee('pw-result-wrap-success', false);
        $response->assertSee('pw-result-wrap-failed', false);
        $response->assertSee('@keyframes pwShake', false);
        $response->assertSee('setPinWaitSuccess(paymentWaiting)', false);
        $response->assertSee('setPinWaitFailed(paymentWaiting,', false);
        $response->assertSee('data-pin-retry', false);
    }

    public function test_edit_page_flags_legacy_uploads_on_template8_page(): void
    {
        Storage::fake('public');
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Edit Template Eight',
            'slug' => 'edit-template-two',
            'template' => 'template8',
            'price' => 1000,
            'video_path' => 'videos/a.mp4',
            'videos' => ['videos/a.mp4'],
            'thumbnails' => ['thumbnails/a.png'],
            'is_active' => true,
        ]);

        $response = $this->get('/pages/'.$page->slug.'/edit');

        $response->assertOk();
        $response->assertSee('Template with uploaded video');
        $response->assertSee('data-bucket-picker', false);
        $response->assertSee('data-legacy="true"', false);
        $response->assertSee('This page still shows its own uploaded videos.');
        $response->assertSee("data-selected='[]'", false);
    }

    public function test_create_page_renders_template9_bucket_picker(): void
    {
        Storage::fake('public');
        $this->createBucketVideos(2);
        session(['admin_authenticated' => true]);

        $response = $this->get('/pages/create');

        $response->assertOk();
        $response->assertSee('value="template9"', false);
        $response->assertSee('Kutombana XXX', false);
        $response->assertSee('bongoSlotsSection', false);
        $response->assertSee('data-bucket-search', false);
        $response->assertSee('submitBongoForm', false);
        $response->assertSee('showFieldErrors', false);
        $response->assertSee('Please pick at least one video from the video bucket.', false);
        $response->assertDontSee('createBongoFilePicker', false);
        $response->assertDontSee('Video title (optional)', false);
    }

    public function test_template9_bucket_videos_stream_by_index(): void
    {
        Storage::fake('public');
        [$first, $second] = $this->createBucketVideos(2);
        session(['admin_authenticated' => true]);

        $this->post('/pages', [
            'title' => 'Kiganja Gallery',
            'template' => 'template9',
            'price' => 1500,
            'is_active' => true,
            'bucket_video_ids' => [$first->id, $second->id],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $page = Page::where('slug', 'kiganja-gallery')->firstOrFail();
        $this->assertSame('template9', $page->template);

        $this->get('/api/page-videos/'.$page->slug.'/stream')->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get('/api/page-videos/'.$page->slug.'/stream?index=1')->assertOk();
        $this->get('/api/page-videos/'.$page->slug.'/stream?index=2')->assertOk();
        $this->get('/api/page-thumbnails/'.$page->slug.'/2')->assertNotFound();
    }

    public function test_template9_background_submit_returns_field_errors_without_redirect(): void
    {
        Storage::fake('public');
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        $thumbnailPath = Storage::disk('public')->putFile('thumbnails', $this->fakePngUpload());
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => '',
            'template' => 'template9',
            'price' => 'not-a-number',
            'video_paths' => json_encode([$videoPath]),
            'thumbnails' => json_encode([$thumbnailPath]),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['title', 'price']);
        $this->assertSame(0, Page::count());
        Storage::disk('public')->assertExists($videoPath);
        Storage::disk('public')->assertExists($thumbnailPath);
    }

    public function test_template8_edit_background_submit_returns_field_errors_and_keeps_page(): void
    {
        Storage::fake('public');
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        $thumbnailPath = Storage::disk('public')->putFile('thumbnails', $this->fakePngUpload());
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Zetu Original',
            'slug' => 'zetu-original',
            'template' => 'template8',
            'price' => 1000,
            'video_path' => $videoPath,
            'videos' => [$videoPath],
            'thumbnails' => [$thumbnailPath],
            'is_active' => true,
        ]);

        $response = $this->put(route('pages.update', $page), [
            'title' => '',
            'template' => 'template8',
            'video_paths' => json_encode([$videoPath]),
            'thumbnails' => json_encode([$thumbnailPath]),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['title']);
        $this->assertSame('Zetu Original', $page->fresh()->title);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function previewDelayTemplates(): array
    {
        return [
            'template7' => ['template7', 'var previewMilliseconds = 7000;'],
            'template8' => ['template8', '}, 7000);'],
            'template9' => ['template9', 'var previewSeconds = 7;'],
        ];
    }

    #[DataProvider('previewDelayTemplates')]
    public function test_gallery_templates_play_for_admin_configured_delay_before_payment(string $template, string $expectedSnippet): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/delay-a.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Delay Gallery '.$template,
            'slug' => 'delay-gallery-'.$template,
            'template' => $template,
            'price' => 1000,
            'payment_delay' => 7,
            'video_path' => 'videos/delay-a.mp4',
            'videos' => ['videos/delay-a.mp4'],
            'thumbnails' => [null],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee($expectedSnippet, false);
        $response->assertDontSee('}, 3000);', false);
    }

    public function test_admin_can_save_preview_delay_for_template8_page(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        session(['admin_authenticated' => true]);

        $response = $this->post('/pages', [
            'title' => 'Zetu Delay',
            'template' => 'template8',
            'price' => 1000,
            'payment_delay' => 10,
            'bucket_video_ids' => [$bucketVideo->id],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertOk();
        $this->assertSame(10, Page::where('slug', 'zetu-delay')->firstOrFail()->payment_delay);
    }

    public function test_gallery_template_titles_come_from_escaped_bucket_names(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        $bucketVideo->update(['name' => 'Demu wa <b>Mwanza</b>']);

        $page = Page::create([
            'title' => 'Named Gallery',
            'slug' => 'named-gallery',
            'template' => 'template8',
            'price' => 1000,
            'is_active' => true,
        ]);
        $page->bucketVideos()->attach($bucketVideo->id, ['position' => 0]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('Demu wa &lt;b&gt;Mwanza&lt;/b&gt;', false);
        $response->assertDontSee('Demu wa <b>Mwanza</b>', false);
    }

    public function test_updating_legacy_gallery_page_without_picking_keeps_its_uploads(): void
    {
        Storage::fake('public');
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        $thumbnailPath = Storage::disk('public')->putFile('thumbnails', $this->fakePngUpload());
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Legacy Gallery',
            'slug' => 'legacy-gallery',
            'template' => 'template9',
            'price' => 1000,
            'video_path' => $videoPath,
            'videos' => [$videoPath],
            'thumbnails' => [$thumbnailPath],
            'video_titles' => ['Old name'],
            'is_active' => true,
        ]);

        $this->put(route('pages.update', $page), ['title' => 'Legacy Gallery Renamed', 'price' => 2000], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk();

        $page->refresh();
        $this->assertSame('Legacy Gallery Renamed', $page->title);
        $this->assertSame([$videoPath], $page->videos);
        $this->assertSame([$thumbnailPath], $page->thumbnails);
        $this->assertSame(['Old name'], $page->video_titles);
        Storage::disk('public')->assertExists([$videoPath, $thumbnailPath]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function galleryTemplates(): array
    {
        return [
            'template7' => ['template7'],
            'template8' => ['template8'],
            'template9' => ['template9'],
        ];
    }

    #[DataProvider('galleryTemplates')]
    public function test_gallery_templates_show_custom_video_titles_with_fallback(string $template): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/named-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('videos/named-b.mp4', $this->fakeMp4Content());

        $page = Page::create([
            'title' => 'Named '.$template,
            'slug' => 'named-'.$template,
            'template' => $template,
            'price' => 1000,
            'video_path' => 'videos/named-a.mp4',
            'videos' => ['videos/named-a.mp4', 'videos/named-b.mp4'],
            'thumbnails' => [null, null],
            'video_titles' => ['Koneksheni <b>mpya</b>', null],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('data-title="Koneksheni &lt;b&gt;mpya&lt;/b&gt;"', false);
        $response->assertDontSee('Koneksheni <b>mpya</b>', false);
        $response->assertSee('data-title="Video 2"', false);
        $response->assertDontSee('data-title="Video 1"', false);
    }

    public function test_picking_bucket_videos_replaces_and_deletes_legacy_uploads(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        $thumbnailPath = Storage::disk('public')->putFile('thumbnails', $this->fakePngUpload());
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Switching Gallery',
            'slug' => 'switching-gallery',
            'template' => 'template9',
            'price' => 1000,
            'video_path' => $videoPath,
            'videos' => [$videoPath],
            'thumbnails' => [$thumbnailPath],
            'video_titles' => ['Old name'],
            'is_active' => true,
        ]);

        $this->put(route('pages.update', $page), [
            'title' => 'Switching Gallery',
            'bucket_video_ids' => [$bucketVideo->id],
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $page->refresh();
        $this->assertSame([$bucketVideo->id], $page->bucketVideos->pluck('id')->all());
        $this->assertNull($page->video_path);
        $this->assertNull($page->videos);
        $this->assertNull($page->thumbnails);
        $this->assertNull($page->video_titles);
        Storage::disk('public')->assertMissing([$videoPath, $thumbnailPath]);
        Storage::disk('public')->assertExists([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
    }

    public function test_public_template9_page_renders_catalogue_and_payment_modal(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/kiganja-a.mp4', $this->fakeMp4Content());
        Storage::disk('public')->put('thumbnails/kiganja-a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lYQ5SAAAAABJRU5ErkJggg=='));

        $page = Page::create([
            'title' => 'Kiganja Gallery',
            'slug' => 'kiganja-gallery',
            'template' => 'template9',
            'price' => 1500,
            'video_path' => 'videos/kiganja-a.mp4',
            'videos' => ['videos/kiganja-a.mp4'],
            'thumbnails' => ['thumbnails/kiganja-a.png'],
            'is_active' => true,
        ]);

        $response = $this->get('/'.$page->slug);

        $response->assertOk();
        $response->assertSee('Kiganja Gallery');
        $response->assertSee('Bado TSh 1,500/= Malizia kisha Save Video Zote');
        $response->assertSee('/api/page-thumbnails/'.$page->slug.'/0', false);
        $response->assertSee('/api/payments/create-order', false);
        $response->assertSee('/api/payments/check-status', false);
        $response->assertSee('openPaymentModal', false);
        $response->assertSee('startPreview', false);
        $response->assertSee('lockPreview', false);
        $response->assertSee('lockOverlay', false);
        $response->assertSee('var previewSeconds = 3;', false);
        $response->assertSee('setTimeout(lockPreview, previewSeconds * 1000)', false);
        $response->assertDontSee('Preview 3s', false);
        $response->assertDontSee('Hakiki bure', false);
        $response->assertSee('Weka namba hapo chini kulipia na kupata full video', false);
        $response->assertSee('<button type="button" class="floating-whatsapp" data-open-payment', false);
        $response->assertDontSee('https://whatsapp.com/channel/0029VbCjxuWBfxoDeaqtPd1e', false);
        $response->assertSee('class="pin-wait"', false);
        $response->assertSee('Tunasubiri uthibitisho wa PIN', false);
        $response->assertSee('setPinWaitSeconds(', false);
        $response->assertSee('@keyframes pwRipple', false);
        $response->assertSee('pw-result-wrap-success', false);
        $response->assertSee('pw-result-wrap-failed', false);
        $response->assertSee('@keyframes pwShake', false);
    }

    public function test_bucket_gallery_page_cannot_be_saved_without_videos(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Edit Template Nine',
            'slug' => 'edit-template-nine',
            'template' => 'template9',
            'price' => 1500,
            'is_active' => true,
        ]);
        $page->bucketVideos()->attach($bucketVideo->id, ['position' => 0]);

        $this->get('/pages/'.$page->slug.'/edit')
            ->assertOk()
            ->assertSee('Kutombana XXX')
            ->assertSee('data-legacy="false"', false);

        $response = $this->put(route('pages.update', $page), ['title' => 'Edit Template Nine'], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('bucket_video_ids');
        $this->assertSame([$bucketVideo->id], $page->fresh()->bucketVideos->pluck('id')->all());
    }

    public function test_deleting_bucket_gallery_page_keeps_shared_bucket_files(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        session(['admin_authenticated' => true]);

        $page = Page::create([
            'title' => 'Doomed Gallery',
            'slug' => 'doomed-gallery',
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
        ]);
        $page->bucketVideos()->attach($bucketVideo->id, ['position' => 0]);

        $this->delete(route('pages.destroy', $page))->assertRedirect('/pages');

        $this->assertModelMissing($page);
        $this->assertDatabaseMissing('bucket_video_page', ['bucket_video_id' => $bucketVideo->id]);
        $this->assertModelExists($bucketVideo);
        Storage::disk('public')->assertExists([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
    }

    public function test_pages_index_renders_selection_checkboxes_and_bulk_delete(): void
    {
        session(['admin_authenticated' => true]);
        $page = Page::create(['title' => 'Selectable', 'slug' => 'selectable', 'template' => 'template1', 'is_active' => true]);

        $response = $this->get(route('pages.index'));

        $response->assertOk();
        $response->assertSee('id="bulkDeleteForm"', false);
        $response->assertSee('action="'.route('pages.bulk-destroy').'"', false);
        $response->assertSee('id="selectAllPages"', false);
        $response->assertSeeInOrder(['name="page_ids[]"', 'value="'.$page->id.'"', 'form="bulkDeleteForm"'], false);
        $response->assertSee('Delete selected');
    }

    public function test_pages_index_without_pages_hides_bulk_actions(): void
    {
        session(['admin_authenticated' => true]);

        $this->get(route('pages.index'))
            ->assertOk()
            ->assertSee('No pages created yet.')
            ->assertDontSee('id="bulkActionsBar"', false);
    }

    public function test_admin_can_bulk_delete_selected_pages_and_their_own_files(): void
    {
        Storage::fake('public');
        [$bucketVideo] = $this->createBucketVideos(1);
        $videoPath = Storage::disk('public')->putFile('videos', $this->fakeMp4Upload());
        $thumbnailPath = Storage::disk('public')->putFile('thumbnails', $this->fakePngUpload());
        session(['admin_authenticated' => true]);

        $legacyPage = Page::create([
            'title' => 'Legacy Upload Page',
            'slug' => 'legacy-upload-page',
            'template' => 'template8',
            'video_path' => $videoPath,
            'videos' => [$videoPath],
            'thumbnails' => [$thumbnailPath],
            'is_active' => true,
        ]);
        $bucketPage = Page::create(['title' => 'Bucket Page', 'slug' => 'bucket-page', 'template' => 'template7', 'is_active' => true]);
        $bucketPage->bucketVideos()->attach($bucketVideo->id, ['position' => 0]);
        $keptPage = Page::create(['title' => 'Kept Page', 'slug' => 'kept-page', 'template' => 'template1', 'is_active' => true]);

        $response = $this->delete(route('pages.bulk-destroy'), ['page_ids' => [$legacyPage->id, $bucketPage->id]]);

        $response->assertRedirect('/pages');
        $response->assertSessionHas('success', '2 pages deleted successfully!');
        $this->assertModelMissing($legacyPage);
        $this->assertModelMissing($bucketPage);
        $this->assertModelExists($keptPage);
        Storage::disk('public')->assertMissing([$videoPath, $thumbnailPath]);
        $this->assertModelExists($bucketVideo);
        $this->assertDatabaseCount('bucket_video_page', 0);
        Storage::disk('public')->assertExists([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
    }

    public function test_bulk_delete_of_one_page_uses_singular_message(): void
    {
        session(['admin_authenticated' => true]);
        $page = Page::create(['title' => 'Only Page', 'slug' => 'only-page', 'template' => 'template1', 'is_active' => true]);

        $this->delete(route('pages.bulk-destroy'), ['page_ids' => [$page->id]])
            ->assertSessionHas('success', '1 page deleted successfully!');

        $this->followingRedirects()->get('/pages')->assertSee('No pages created yet.');
    }

    public function test_bulk_delete_requires_a_selection(): void
    {
        session(['admin_authenticated' => true]);
        $page = Page::create(['title' => 'Untouched', 'slug' => 'untouched', 'template' => 'template1', 'is_active' => true]);

        $response = $this->from('/pages')->delete(route('pages.bulk-destroy'), []);

        $response->assertRedirect('/pages');
        $response->assertSessionHasErrors(['page_ids' => 'Select at least one page to delete.']);
        $this->assertModelExists($page);
    }

    public function test_bulk_delete_with_an_unknown_page_deletes_nothing(): void
    {
        session(['admin_authenticated' => true]);
        $page = Page::create(['title' => 'Safe Page', 'slug' => 'safe-page', 'template' => 'template1', 'is_active' => true]);

        $response = $this->from('/pages')->delete(route('pages.bulk-destroy'), ['page_ids' => [$page->id, 999]]);

        $response->assertSessionHasErrors('page_ids.1');
        $this->assertModelExists($page);
    }

    public function test_guest_cannot_bulk_delete_pages(): void
    {
        $page = Page::create(['title' => 'Guarded', 'slug' => 'guarded', 'template' => 'template1', 'is_active' => true]);

        $this->delete(route('pages.bulk-destroy'), ['page_ids' => [$page->id]])->assertRedirect('/login');
        $this->assertModelExists($page);
    }
}
