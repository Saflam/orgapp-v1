<?php

namespace Modules\News\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Core\Services\NotificationService;
use Modules\News\Enums\NewsStatus;
use Modules\News\Jobs\DispatchNewsPublicationNotifications;
use Modules\News\Models\News;
use Modules\News\Services\NewsPublishingService;
use Tests\TestCase;

class NewsNotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishing_dispatches_notification_job_when_notifications_are_enabled(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $news = $this->makeNews($organization, $author, true);

        app(NewsPublishingService::class)->publish($news, $organization, $author->id);

        Queue::assertPushed(DispatchNewsPublicationNotifications::class, function ($job) use ($news, $organization): bool {
            return $job->newsId === $news->id
                && $job->organizationId === $organization->id
                && $job->publishedAt !== '';
        });
    }

    public function test_already_published_news_cannot_be_published_again(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $news = $this->makeNews($organization, $author, true);
        $publishing = app(NewsPublishingService::class);

        $publishing->publish($news, $organization, $author->id);

        $this->expectException(ValidationException::class);
        $publishing->publish($news->fresh(), $organization, $author->id);
    }

    public function test_publishing_does_not_dispatch_notification_job_when_notifications_are_disabled(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $news = $this->makeNews($organization, $author, false);

        app(NewsPublishingService::class)->publish($news, $organization, $author->id);

        Queue::assertNotPushed(DispatchNewsPublicationNotifications::class);
    }

    public function test_public_news_notifies_only_active_members_of_its_organization(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $activeOne = User::factory()->create();
        $activeTwo = User::factory()->create();
        $inactive = User::factory()->create();
        $otherOrganizationUser = User::factory()->create();

        $this->addMembership($organization, $activeOne, 'active');
        $this->addMembership($organization, $activeTwo, 'active');
        $this->addMembership($organization, $inactive, 'inactive');
        $otherOrganization = Organization::factory()->create();
        $this->addMembership($otherOrganization, $otherOrganizationUser, 'active');

        $news = $this->makeNews($organization, $author, true, 'public');
        $news->forceFill(['status' => NewsStatus::PUBLISHED, 'published_at' => now()])->save();

        $receivedUserIds = [];
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyOnce')->twice()->andReturnUsing(
            function (...$arguments) use (&$receivedUserIds): array {
                $receivedUserIds[] = $arguments[1]->id;
                $this->assertSame('news.published', $arguments[2]);
                $this->assertSame('News', $arguments[7]);
                $this->assertSame('marketing', $arguments[8]);
                return [];
            },
        );

        $job = new DispatchNewsPublicationNotifications(
            $news->id,
            $organization->id,
            $news->published_at->utc()->format('Y-m-d H:i:s'),
        );
        $job->handle($notifications);

        sort($receivedUserIds);
        $expected = [$activeOne->id, $activeTwo->id];
        sort($expected);
        $this->assertSame($expected, $receivedUserIds);
    }

    public function test_restricted_news_notifies_only_snapshotted_users_with_current_active_organization_access(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $eligible = User::factory()->create();
        $inactiveSnapshotUser = User::factory()->create();
        $activeButNotSnapshotted = User::factory()->create();

        $this->addMembership($organization, $eligible, 'active');
        $this->addMembership($organization, $inactiveSnapshotUser, 'inactive');
        $this->addMembership($organization, $activeButNotSnapshotted, 'active');

        $news = $this->makeNews($organization, $author, true, 'restricted');
        $news->forceFill(['status' => NewsStatus::PUBLISHED, 'published_at' => now()])->save();

        foreach ([$eligible, $inactiveSnapshotUser] as $user) {
            DB::table('news_audience_snapshots')->insert([
                'news_id' => $news->id,
                'user_id' => $user->id,
                'matched_audiences' => json_encode([['provider' => 'member', 'type' => 'all_members', 'id' => null]]),
                'captured_at' => now(),
            ]);
        }

        $receivedUserIds = [];
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyOnce')->once()->andReturnUsing(
            function (...$arguments) use (&$receivedUserIds): array {
                $receivedUserIds[] = $arguments[1]->id;
                return [];
            },
        );

        $job = new DispatchNewsPublicationNotifications(
            $news->id,
            $organization->id,
            $news->published_at->utc()->format('Y-m-d H:i:s'),
        );
        $job->handle($notifications);

        $this->assertSame([$eligible->id], $receivedUserIds);
    }

    public function test_notification_job_does_nothing_if_news_is_no_longer_published(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $news = $this->makeNews($organization, $author, true);

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notifyOnce');

        (new DispatchNewsPublicationNotifications(
            $news->id,
            $organization->id,
            now()->format('Y-m-d H:i:s'),
        ))->handle($notifications);

        $this->assertSame(NewsStatus::DRAFT, $news->fresh()->status);
    }

    private function makeNews(Organization $organization, User $author, bool $notify, string $visibility = 'public'): News
    {
        return News::query()->create([
            'organization_id' => $organization->id,
            'author_id' => $author->id,
            'title' => 'News notification test',
            'slug' => 'news-notification-'.str()->random(12),
            'summary' => 'A short announcement.',
            'content_html' => '<p>News content</p>',
            'status' => NewsStatus::DRAFT->value,
            'visibility' => $visibility,
            'notification_enabled' => $notify,
        ]);
    }

    private function addMembership(Organization $organization, User $user, string $status): void
    {
        DB::table('organization_memberships')->insert([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
