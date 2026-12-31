<?php

namespace Tests\Feature;

use App\Models\BucketVideo;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BucketVideoControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function fakeMp4Upload(string $name = 'video.mp4'): UploadedFile
    {
        $content = pack('N', 24).'ftypisom'.pack('N', 0).'isom'.str_repeat('A', 1024 * 32);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function fakePngUpload(string $name = 'thumb.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAFgwJ/lYQ5SAAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    private function storedBucketVideo(string $name = 'Stored Clip'): BucketVideo
    {
        $videoPath = Storage::disk('public')->putFile('bucket-videos', $this->fakeMp4Upload());
        $thumbnailPath = Storage::disk('public')->putFile('bucket-thumbnails', $this->fakePngUpload());

        return BucketVideo::factory()->create([
            'name' => $name,
            'video_path' => $videoPath,
            'thumbnail_path' => $thumbnailPath,
        ]);
    }

    private function galleryPageUsing(BucketVideo $bucketVideo, string $title = 'Gallery Page'): Page
    {
        $page = Page::create([
            'title' => $title,
            'slug' => str($title)->slug()->value(),
            'template' => 'template7',
            'price' => 1000,
            'is_active' => true,
        ]);
        $page->bucketVideos()->attach($bucketVideo->id, ['position' => 0]);

        return $page;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('video-bucket.index'))->assertRedirect('/login');
        $this->post(route('video-bucket.store'))->assertRedirect('/login');
    }

    public function test_index_lists_bucket_videos_with_usage_count(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo('Mwanza Clip');
        $this->galleryPageUsing($bucketVideo, 'First Gallery');
        $this->galleryPageUsing($bucketVideo, 'Second Gallery');

        $response = $this->get(route('video-bucket.index'));

        $response->assertOk();
        $response->assertSee('Mwanza Clip');
        $response->assertSee('Used by 2 pages');
        $response->assertSee(route('video-bucket.edit', $bucketVideo), false);
    }

    public function test_index_shows_empty_state(): void
    {
        session(['admin_authenticated' => true]);

        $this->get(route('video-bucket.index'))
            ->assertOk()
            ->assertSee('The bucket is empty.');
    }

    public function test_admin_can_upload_video_with_thumbnail_and_name(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->post(route('video-bucket.store'), [
            'name' => 'New Clip',
            'video' => $this->fakeMp4Upload(),
            'thumbnail' => $this->fakePngUpload(),
        ]);

        $response->assertRedirect(route('video-bucket.index'));
        $response->assertSessionHas('success');

        $bucketVideo = BucketVideo::sole();
        $this->assertSame('New Clip', $bucketVideo->name);
        $this->assertStringStartsWith('bucket-videos/', $bucketVideo->video_path);
        $this->assertStringStartsWith('bucket-thumbnails/', $bucketVideo->thumbnail_path);
        Storage::disk('public')->assertExists([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
    }

    public function test_fully_uploaded_video_can_be_added_to_the_bucket(): void
    {
        session(['admin_authenticated' => true]);
        $video = $this->fakeMp4Upload();

        $pendingPath = $this->postJson(route('video-bucket.upload-video'), [
            'video' => $video,
            'video_size' => $video->getSize(),
        ])->assertOk()->json('data.video_path');

        $this->assertStringStartsWith('bucket-uploads/', $pendingPath);
        Storage::disk('public')->assertExists($pendingPath);
        $this->assertSame(0, BucketVideo::count());

        $this->post(route('video-bucket.store'), [
            'name' => 'Uploaded First',
            'video_path' => $pendingPath,
            'thumbnail' => $this->fakePngUpload(),
        ])->assertRedirect(route('video-bucket.index'))->assertSessionHas('success');

        $bucketVideo = BucketVideo::sole();
        $this->assertStringStartsWith('bucket-videos/', $bucketVideo->video_path);
        Storage::disk('public')->assertExists($bucketVideo->video_path);
        Storage::disk('public')->assertMissing($pendingPath);
    }

    public function test_incomplete_video_upload_is_rejected_and_discarded(): void
    {
        session(['admin_authenticated' => true]);
        $video = $this->fakeMp4Upload();

        $this->postJson(route('video-bucket.upload-video'), [
            'video' => $video,
            'video_size' => $video->getSize() + 1,
        ])->assertUnprocessable()->assertJsonPath('message', 'The video was not fully uploaded. Please try again.');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_video_upload_rejects_wrong_file_type_and_missing_size(): void
    {
        session(['admin_authenticated' => true]);

        $this->postJson(route('video-bucket.upload-video'), [
            'video' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['video', 'video_size']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_only_pending_uploads_can_be_added_by_path(): void
    {
        session(['admin_authenticated' => true]);
        $existing = $this->storedBucketVideo();

        foreach ([$existing->video_path, 'bucket-uploads/missing.mp4', 'bucket-uploads/../'.$existing->video_path] as $videoPath) {
            $this->post(route('video-bucket.store'), [
                'name' => 'Borrowed',
                'video_path' => $videoPath,
                'thumbnail' => $this->fakePngUpload(),
            ])->assertSessionHasErrors('video_path');
        }

        $this->assertSame(1, BucketVideo::count());
        Storage::disk('public')->assertExists($existing->video_path);
    }

    public function test_uploaded_video_is_kept_when_other_fields_are_invalid(): void
    {
        session(['admin_authenticated' => true]);
        $pendingPath = Storage::disk('public')->putFile('bucket-uploads', $this->fakeMp4Upload());

        $this->followingRedirects()
            ->from(route('video-bucket.index'))
            ->post(route('video-bucket.store'), ['name' => 'No Thumbnail', 'video_path' => $pendingPath])
            ->assertOk()
            ->assertSee('value="'.$pendingPath.'"', false);

        Storage::disk('public')->assertExists($pendingPath);
    }

    public function test_abandoned_uploads_are_deleted_after_a_day(): void
    {
        session(['admin_authenticated' => true]);
        $disk = Storage::disk('public');
        $stalePath = $disk->putFile('bucket-uploads', $this->fakeMp4Upload());
        $recentPath = $disk->putFile('bucket-uploads', $this->fakeMp4Upload());
        touch($disk->path($stalePath), now()->subHours(25)->getTimestamp());
        $video = $this->fakeMp4Upload();

        $this->postJson(route('video-bucket.upload-video'), [
            'video' => $video,
            'video_size' => $video->getSize(),
        ])->assertOk();

        $disk->assertMissing($stalePath);
        $disk->assertExists($recentPath);
    }

    public function test_guest_cannot_upload_video(): void
    {
        $this->post(route('video-bucket.upload-video'))->assertRedirect('/login');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_upload_requires_name_video_and_thumbnail(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->post(route('video-bucket.store'), []);

        $response->assertSessionHasErrors(['name', 'video', 'thumbnail']);
        $this->assertSame(0, BucketVideo::count());
    }

    public function test_upload_rejects_wrong_file_types(): void
    {
        session(['admin_authenticated' => true]);

        $response = $this->post(route('video-bucket.store'), [
            'name' => 'Bad Files',
            'video' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
            'thumbnail' => UploadedFile::fake()->create('clip.pdf', 10, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors(['video', 'thumbnail']);
        $this->assertSame(0, BucketVideo::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_edit_page_lists_pages_using_the_video(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo();
        $page = $this->galleryPageUsing($bucketVideo, 'Linked Gallery');

        $this->get(route('video-bucket.edit', $bucketVideo))
            ->assertOk()
            ->assertSee('Used by 1 page')
            ->assertSee('Linked Gallery')
            ->assertSee(route('pages.edit', $page), false);
    }

    public function test_admin_can_rename_without_touching_files(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo('Old Name');
        $originalPaths = [$bucketVideo->video_path, $bucketVideo->thumbnail_path];

        $this->put(route('video-bucket.update', $bucketVideo), ['name' => 'New Name'])
            ->assertRedirect(route('video-bucket.index'));

        $bucketVideo->refresh();
        $this->assertSame('New Name', $bucketVideo->name);
        $this->assertSame($originalPaths, [$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
        Storage::disk('public')->assertExists($originalPaths);
    }

    public function test_replacing_files_deletes_the_old_ones(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo();
        $oldPaths = [$bucketVideo->video_path, $bucketVideo->thumbnail_path];

        $this->put(route('video-bucket.update', $bucketVideo), [
            'name' => 'Replaced',
            'video' => $this->fakeMp4Upload('new.mp4'),
            'thumbnail' => $this->fakePngUpload('new.png'),
        ])->assertRedirect(route('video-bucket.index'));

        $bucketVideo->refresh();
        Storage::disk('public')->assertMissing($oldPaths);
        Storage::disk('public')->assertExists([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
        $this->assertNotContains($bucketVideo->video_path, $oldPaths);
    }

    public function test_renamed_bucket_video_title_shows_on_every_page_using_it(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo('Before');
        $page = $this->galleryPageUsing($bucketVideo);

        $this->put(route('video-bucket.update', $bucketVideo), ['name' => 'After Rename']);

        $this->get('/'.$page->slug)
            ->assertOk()
            ->assertSee('data-title="After Rename"', false);
    }

    public function test_unused_bucket_video_can_be_deleted_with_its_files(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo();
        $paths = [$bucketVideo->video_path, $bucketVideo->thumbnail_path];

        $this->delete(route('video-bucket.destroy', $bucketVideo))
            ->assertRedirect(route('video-bucket.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($bucketVideo);
        Storage::disk('public')->assertMissing($paths);
    }

    public function test_deleting_bucket_video_in_use_removes_it_from_its_pages(): void
    {
        session(['admin_authenticated' => true]);
        $bucketVideo = $this->storedBucketVideo('Doomed Clip');
        $keptVideo = $this->storedBucketVideo('Kept Clip');
        $paths = [$bucketVideo->video_path, $bucketVideo->thumbnail_path];
        $page = $this->galleryPageUsing($bucketVideo, 'First Gallery');
        $page->bucketVideos()->attach($keptVideo->id, ['position' => 1]);
        $this->galleryPageUsing($bucketVideo, 'Second Gallery');

        $this->delete(route('video-bucket.destroy', $bucketVideo))
            ->assertRedirect(route('video-bucket.index'))
            ->assertSessionHas('success', 'Bucket video deleted and removed from 2 pages.');

        $this->assertModelMissing($bucketVideo);
        $this->assertDatabaseMissing('bucket_video_page', ['bucket_video_id' => $bucketVideo->id]);
        Storage::disk('public')->assertMissing($paths);
        Storage::disk('public')->assertExists([$keptVideo->video_path, $keptVideo->thumbnail_path]);

        $this->get('/'.$page->slug)
            ->assertOk()
            ->assertSee('Kept Clip')
            ->assertDontSee('Doomed Clip');
    }

    public function test_gallery_pages_still_load_after_their_only_video_is_deleted(): void
    {
        session(['admin_authenticated' => true]);

        foreach (['template7', 'template8', 'template9'] as $template) {
            $bucketVideo = $this->storedBucketVideo('Only Clip');
            $page = $this->galleryPageUsing($bucketVideo, 'Gallery '.$template);
            $page->update(['template' => $template]);

            $this->delete(route('video-bucket.destroy', $bucketVideo))->assertSessionHas('success');

            $this->get('/'.$page->slug)->assertOk()->assertDontSee('Only Clip');
        }
    }

    public function test_index_warns_before_deleting_a_video_in_use(): void
    {
        session(['admin_authenticated' => true]);
        $this->galleryPageUsing($this->storedBucketVideo());

        $this->get(route('video-bucket.index'))
            ->assertOk()
            ->assertSee('This video is used by 1 page and will be removed from there too.')
            ->assertDontSee('Remove it from every page before deleting');
    }

    public function test_guest_cannot_delete_bucket_video(): void
    {
        $bucketVideo = $this->storedBucketVideo();

        $this->delete(route('video-bucket.destroy', $bucketVideo))->assertRedirect('/login');

        $this->assertModelExists($bucketVideo);
        Storage::disk('public')->assertExists([$bucketVideo->video_path, $bucketVideo->thumbnail_path]);
    }
}
