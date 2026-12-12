<?php

namespace Modules\Articles\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Core\Services\NotificationService;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Jobs\DispatchArticlePublicationNotifications;
use Modules\Articles\Models\Article;
use Modules\Articles\Services\ArticlePublishingService;
use Tests\TestCase;

class ArticleNotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishing_dispatches_notification_job_when_notifications_are_enabled(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $article = $this->makeArticle($organization, $author, true);

        app(ArticlePublishingService::class)->publish($article, $organization, $author->id);

        Queue::assertPushed(DispatchArticlePublicationNotifications::class, function ($job) use ($article, $organization): bool {
            return $job->articleId === $article->id
                && $job->organizationId === $organization->id
                && $job->publishedAt !== '';
        });
    }

    public function test_already_published_article_cannot_be_published_again(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $article = $this->makeArticle($organization, $author, true);
        $publishing = app(ArticlePublishingService::class);

        $publishing->publish($article, $organization, $author->id);

        $this->expectException(ValidationException::class);
        $publishing->publish($article->fresh(), $organization, $author->id);
    }

    public function test_publishing_does_not_dispatch_notification_job_when_notifications_are_disabled(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $article = $this->makeArticle($organization, $author, false);

        app(ArticlePublishingService::class)->publish($article, $organization, $author->id);

        Queue::assertNotPushed(DispatchArticlePublicationNotifications::class);
    }

    public function test_public_article_notifies_only_active_members_of_its_organization(): void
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

        $article = $this->makeArticle($organization, $author, true, 'public');
        $article->forceFill(['status' => ArticleStatus::PUBLISHED, 'published_at' => now()])->save();

        $receivedUserIds = [];
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notifyOnce')->twice()->andReturnUsing(
            function (...$arguments) use (&$receivedUserIds): array {
                $receivedUserIds[] = $arguments[1]->id;
                $this->assertSame('articles.published', $arguments[2]);
                $this->assertSame('Articles', $arguments[7]);
                $this->assertSame('marketing', $arguments[8]);
                return [];
            },
        );

        $job = new DispatchArticlePublicationNotifications(
            $article->id,
            $organization->id,
            $article->published_at->utc()->format('Y-m-d H:i:s'),
        );
        $job->handle($notifications);

        sort($receivedUserIds);
        $expected = [$activeOne->id, $activeTwo->id];
        sort($expected);
        $this->assertSame($expected, $receivedUserIds);
    }

    public function test_restricted_article_notifies_only_snapshotted_users_with_current_active_organization_access(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $eligible = User::factory()->create();
        $inactiveSnapshotUser = User::factory()->create();
        $activeButNotSnapshotted = User::factory()->create();

        $this->addMembership($organization, $eligible, 'active');
        $this->addMembership($organization, $inactiveSnapshotUser, 'inactive');
        $this->addMembership($organization, $activeButNotSnapshotted, 'active');

        $article = $this->makeArticle($organization, $author, true, 'restricted');
        $article->forceFill(['status' => ArticleStatus::PUBLISHED, 'published_at' => now()])->save();

        foreach ([$eligible, $inactiveSnapshotUser] as $user) {
            DB::table('article_audience_snapshots')->insert([
                'article_id' => $article->id,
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

        $job = new DispatchArticlePublicationNotifications(
            $article->id,
            $organization->id,
            $article->published_at->utc()->format('Y-m-d H:i:s'),
        );
        $job->handle($notifications);

        $this->assertSame([$eligible->id], $receivedUserIds);
    }

    public function test_notification_job_does_nothing_if_article_is_no_longer_published(): void
    {
        $organization = Organization::factory()->create();
        $author = User::factory()->create();
        $article = $this->makeArticle($organization, $author, true);

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notifyOnce');

        (new DispatchArticlePublicationNotifications(
            $article->id,
            $organization->id,
            now()->format('Y-m-d H:i:s'),
        ))->handle($notifications);

        $this->assertSame(ArticleStatus::DRAFT, $article->fresh()->status);
    }

    private function makeArticle(Organization $organization, User $author, bool $notify, string $visibility = 'public'): Article
    {
        return Article::query()->create([
            'organization_id' => $organization->id,
            'author_id' => $author->id,
            'title' => 'Article notification test',
            'title_english' => 'Article notification test',
            'slug' => 'article-notification-'.str()->random(12),
            'content_html' => '<p>Article content</p>',
            'status' => ArticleStatus::DRAFT->value,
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
