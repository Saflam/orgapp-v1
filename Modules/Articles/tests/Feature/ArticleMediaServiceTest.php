<?php

namespace Modules\Articles\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\Articles\Models\Article;
use Modules\Articles\Services\ArticleMediaService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class ArticleMediaServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_featured_image_is_single_file_and_replacement_removes_previous_media(): void
    {
        $article = $this->makeArticle();
        $service = app(ArticleMediaService::class);

        $first = $service->storeFeatured($article, UploadedFile::fake()->image('first.jpg', 640, 480));
        $second = $service->storeFeatured($article, UploadedFile::fake()->image('second.jpg', 800, 600));

        $this->assertDatabaseMissing('media', ['id' => $first->id]);
        $this->assertDatabaseHas('media', [
            'id' => $second->id,
            'model_id' => $article->id,
            'collection_name' => ArticleMediaService::FEATURED_COLLECTION,
            'disk' => 'local',
        ]);
        $this->assertCount(1, $article->fresh()->getMedia(ArticleMediaService::FEATURED_COLLECTION));
    }

    public function test_multiple_inline_images_can_be_stored_and_removed_individually(): void
    {
        $article = $this->makeArticle();
        $service = app(ArticleMediaService::class);

        $stored = $service->storeInline($article, [
            UploadedFile::fake()->image('one.png', 640, 480),
            UploadedFile::fake()->image('two.webp', 800, 600),
        ]);

        $this->assertCount(2, $article->fresh()->getMedia(ArticleMediaService::INLINE_COLLECTION));

        $service->remove($article, $stored[0]->id);

        $this->assertDatabaseMissing('media', ['id' => $stored[0]->id]);
        $this->assertDatabaseHas('media', ['id' => $stored[1]->id]);
    }

    public function test_media_from_another_article_item_cannot_be_removed(): void
    {
        $firstArticle = $this->makeArticle();
        $secondArticle = $this->makeArticle();
        $media = app(ArticleMediaService::class)->storeFeatured(
            $firstArticle,
            UploadedFile::fake()->image('private.jpg', 640, 480),
        );

        try {
            app(ArticleMediaService::class)->remove($secondArticle, $media->id);
            $this->fail('Expected media ownership protection to reject the deletion.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertDatabaseHas('media', ['id' => $media->id]);
        }
    }

    private function makeArticle(): Article
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();

        return Article::query()->create([
            'organization_id' => $organization->id,
            'author_id' => $author->id,
            'title' => 'Malayalam വാർത്ത',
            'title_english' => 'Malayalam news',
            'slug' => 'article-'.str()->random(12),
            'content_html' => '<p>കേരള വാർത്ത</p>',
            'status' => 'draft',
            'visibility' => 'public',
        ]);
    }
}
