<?php

namespace Modules\News\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\News\Models\News;
use Modules\News\Services\NewsMediaService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class NewsMediaServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_featured_image_is_single_file_and_replacement_removes_previous_media(): void
    {
        $news = $this->makeNews();
        $service = app(NewsMediaService::class);

        $first = $service->storeFeatured($news, UploadedFile::fake()->image('first.jpg', 640, 480));
        $second = $service->storeFeatured($news, UploadedFile::fake()->image('second.jpg', 800, 600));

        $this->assertDatabaseMissing('media', ['id' => $first->id]);
        $this->assertDatabaseHas('media', [
            'id' => $second->id,
            'model_id' => $news->id,
            'collection_name' => NewsMediaService::FEATURED_COLLECTION,
            'disk' => 'local',
        ]);
        $this->assertCount(1, $news->fresh()->getMedia(NewsMediaService::FEATURED_COLLECTION));
    }

    public function test_multiple_inline_images_can_be_stored_and_removed_individually(): void
    {
        $news = $this->makeNews();
        $service = app(NewsMediaService::class);

        $stored = $service->storeInline($news, [
            UploadedFile::fake()->image('one.png', 640, 480),
            UploadedFile::fake()->image('two.webp', 800, 600),
        ]);

        $this->assertCount(2, $news->fresh()->getMedia(NewsMediaService::INLINE_COLLECTION));

        $service->remove($news, $stored[0]->id);

        $this->assertDatabaseMissing('media', ['id' => $stored[0]->id]);
        $this->assertDatabaseHas('media', ['id' => $stored[1]->id]);
    }

    public function test_media_from_another_news_item_cannot_be_removed(): void
    {
        $firstNews = $this->makeNews();
        $secondNews = $this->makeNews();
        $media = app(NewsMediaService::class)->storeFeatured(
            $firstNews,
            UploadedFile::fake()->image('private.jpg', 640, 480),
        );

        try {
            app(NewsMediaService::class)->remove($secondNews, $media->id);
            $this->fail('Expected media ownership protection to reject the deletion.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertDatabaseHas('media', ['id' => $media->id]);
        }
    }

    private function makeNews(): News
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();

        return News::query()->create([
            'organization_id' => $organization->id,
            'author_id' => $author->id,
            'title' => 'Malayalam വാർത്ത',
            'slug' => 'news-'.str()->random(12),
            'content_html' => '<p>കേരള വാർത്ത</p>',
            'status' => 'draft',
            'visibility' => 'public',
        ]);
    }
}
