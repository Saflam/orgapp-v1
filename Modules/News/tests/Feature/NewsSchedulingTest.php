<?php

namespace Modules\News\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\News\Enums\NewsStatus;
use Modules\News\Models\News;
use Modules\News\Services\NewsAudienceService;
use Modules\News\Services\NewsPublishingService;
use Modules\News\Services\NewsSchedulingService;
use Tests\TestCase;

class NewsSchedulingTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_schedule_time_is_converted_to_utc_using_organization_timezone(): void
    {
        $organization = Organization::factory()->create(['timezone' => 'Asia/Kolkata']);
        $news = $this->makeNews($organization);
        $localTime = Carbon::now('Asia/Kolkata')->addDays(2)->startOfMinute();

        $scheduled = app(NewsSchedulingService::class)->schedule(
            $news,
            $organization,
            $localTime->format('Y-m-d\\TH:i'),
            $news->author_id,
        );

        $this->assertSame(NewsStatus::SCHEDULED, $scheduled->status);
        $this->assertSame(
            $localTime->copy()->utc()->format('Y-m-d H:i:s'),
            $scheduled->scheduled_at->copy()->utc()->format('Y-m-d H:i:s'),
        );
        $this->assertDatabaseHas('news_revisions', [
            'news_id' => $news->id,
            'event' => 'scheduled',
        ]);
    }

    public function test_schedule_rejects_a_time_that_is_not_in_the_future(): void
    {
        $organization = Organization::factory()->create(['timezone' => 'Asia/Kolkata']);
        $news = $this->makeNews($organization);

        $this->expectException(ValidationException::class);
        app(NewsSchedulingService::class)->schedule(
            $news,
            $organization,
            Carbon::now('Asia/Kolkata')->subMinute()->format('Y-m-d\\TH:i'),
            $news->author_id,
        );
    }

    public function test_scheduled_publication_can_be_cancelled_back_to_draft(): void
    {
        $organization = Organization::factory()->create();
        $news = $this->makeNews($organization);
        $news->forceFill([
            'status' => NewsStatus::SCHEDULED->value,
            'scheduled_at' => now('UTC')->addDay(),
        ])->save();

        $cancelled = app(NewsSchedulingService::class)->cancel($news, $organization, $news->author_id);

        $this->assertSame(NewsStatus::DRAFT, $cancelled->status);
        $this->assertNull($cancelled->scheduled_at);
        $this->assertDatabaseHas('news_revisions', [
            'news_id' => $news->id,
            'event' => 'schedule_cancelled',
        ]);
    }

    public function test_due_scheduled_news_is_published_and_audience_is_snapshotted_at_publication(): void
    {
        $organization = Organization::factory()->create();
        $news = $this->makeNews($organization);
        $news->forceFill([
            'status' => NewsStatus::SCHEDULED->value,
            'scheduled_at' => now('UTC')->subMinute(),
        ])->save();

        $audiences = \Mockery::mock(NewsAudienceService::class);
        $audiences->shouldReceive('snapshot')->once();
        $this->app->instance(NewsAudienceService::class, $audiences);

        $published = app(NewsPublishingService::class)->publishScheduled($news);

        $this->assertTrue($published);
        $this->assertSame(NewsStatus::PUBLISHED, $news->fresh()->status);
        $this->assertNull($news->fresh()->scheduled_at);
        $this->assertNotNull($news->fresh()->published_at);
        $this->assertDatabaseHas('news_revisions', [
            'news_id' => $news->id,
            'event' => 'scheduled_published',
        ]);
    }

    public function test_not_yet_due_scheduled_news_is_not_published(): void
    {
        $organization = Organization::factory()->create();
        $news = $this->makeNews($organization);
        $news->forceFill([
            'status' => NewsStatus::SCHEDULED->value,
            'scheduled_at' => now('UTC')->addDay(),
        ])->save();

        $audiences = \Mockery::mock(NewsAudienceService::class);
        $audiences->shouldNotReceive('snapshot');
        $this->app->instance(NewsAudienceService::class, $audiences);

        $this->assertFalse(app(NewsPublishingService::class)->publishScheduled($news));
        $this->assertSame(NewsStatus::SCHEDULED, $news->fresh()->status);
    }

    private function makeNews(Organization $organization): News
    {
        $author = User::factory()->create();

        return News::query()->create([
            'organization_id' => $organization->id,
            'author_id' => $author->id,
            'title' => 'Scheduled news',
            'slug' => 'scheduled-news-'.str()->random(10),
            'content_html' => '<p>Scheduled content</p>',
            'status' => NewsStatus::DRAFT->value,
            'visibility' => 'public',
        ]);
    }
}
