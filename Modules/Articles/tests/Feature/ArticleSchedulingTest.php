<?php

namespace Modules\Articles\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Models\Article;
use Modules\Articles\Services\ArticleAudienceService;
use Modules\Articles\Services\ArticlePublishingService;
use Modules\Articles\Services\ArticleSchedulingService;
use Tests\TestCase;

class ArticleSchedulingTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_schedule_time_is_converted_to_utc_using_organization_timezone(): void
    {
        $organization = Organization::factory()->create(['timezone' => 'Asia/Kolkata']);
        $article = $this->makeArticle($organization);
        $localTime = Carbon::now('Asia/Kolkata')->addDays(2)->startOfMinute();

        $scheduled = app(ArticleSchedulingService::class)->schedule(
            $article,
            $organization,
            $localTime->format('Y-m-d\\TH:i'),
            $article->author_id,
        );

        $this->assertSame(ArticleStatus::SCHEDULED, $scheduled->status);
        $this->assertSame(
            $localTime->copy()->utc()->format('Y-m-d H:i:s'),
            $scheduled->scheduled_at->copy()->utc()->format('Y-m-d H:i:s'),
        );
        $this->assertDatabaseHas('article_revisions', [
            'article_id' => $article->id,
            'event' => 'scheduled',
        ]);
    }

    public function test_schedule_rejects_a_time_that_is_not_in_the_future(): void
    {
        $organization = Organization::factory()->create(['timezone' => 'Asia/Kolkata']);
        $article = $this->makeArticle($organization);

        $this->expectException(ValidationException::class);
        app(ArticleSchedulingService::class)->schedule(
            $article,
            $organization,
            Carbon::now('Asia/Kolkata')->subMinute()->format('Y-m-d\\TH:i'),
            $article->author_id,
        );
    }

    public function test_scheduled_publication_can_be_cancelled_back_to_draft(): void
    {
        $organization = Organization::factory()->create();
        $article = $this->makeArticle($organization);
        $article->forceFill([
            'status' => ArticleStatus::SCHEDULED->value,
            'scheduled_at' => now('UTC')->addDay(),
        ])->save();

        $cancelled = app(ArticleSchedulingService::class)->cancel($article, $organization, $article->author_id);

        $this->assertSame(ArticleStatus::DRAFT, $cancelled->status);
        $this->assertNull($cancelled->scheduled_at);
        $this->assertDatabaseHas('article_revisions', [
            'article_id' => $article->id,
            'event' => 'schedule_cancelled',
        ]);
    }

    public function test_due_scheduled_article_is_published_and_audience_is_snapshotted_at_publication(): void
    {
        $organization = Organization::factory()->create();
        $article = $this->makeArticle($organization);
        $article->forceFill([
            'status' => ArticleStatus::SCHEDULED->value,
            'scheduled_at' => now('UTC')->subMinute(),
        ])->save();

        $audiences = \Mockery::mock(ArticleAudienceService::class);
        $audiences->shouldReceive('snapshot')->once();
        $this->app->instance(ArticleAudienceService::class, $audiences);

        $published = app(ArticlePublishingService::class)->publishScheduled($article);

        $this->assertTrue($published);
        $this->assertSame(ArticleStatus::PUBLISHED, $article->fresh()->status);
        $this->assertNull($article->fresh()->scheduled_at);
        $this->assertNotNull($article->fresh()->published_at);
        $this->assertDatabaseHas('article_revisions', [
            'article_id' => $article->id,
            'event' => 'scheduled_published',
        ]);
    }

    public function test_not_yet_due_scheduled_article_is_not_published(): void
    {
        $organization = Organization::factory()->create();
        $article = $this->makeArticle($organization);
        $article->forceFill([
            'status' => ArticleStatus::SCHEDULED->value,
            'scheduled_at' => now('UTC')->addDay(),
        ])->save();

        $audiences = \Mockery::mock(ArticleAudienceService::class);
        $audiences->shouldNotReceive('snapshot');
        $this->app->instance(ArticleAudienceService::class, $audiences);

        $this->assertFalse(app(ArticlePublishingService::class)->publishScheduled($article));
        $this->assertSame(ArticleStatus::SCHEDULED, $article->fresh()->status);
    }

    private function makeArticle(Organization $organization): Article
    {
        $author = User::factory()->create();

        return Article::query()->create([
            'organization_id' => $organization->id,
            'author_id' => $author->id,
            'title' => 'Scheduled article',
            'title_english' => 'Scheduled article',
            'slug' => 'scheduled-article-'.str()->random(10),
            'content_html' => '<p>Scheduled content</p>',
            'status' => ArticleStatus::DRAFT->value,
            'visibility' => 'public',
        ]);
    }
}
