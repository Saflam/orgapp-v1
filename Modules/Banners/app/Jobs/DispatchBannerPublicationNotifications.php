<?php

namespace Modules\Banners\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Core\Services\NotificationService;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Models\Banner;

/**
 * Delivers a published Banner announcement to the users who can currently read it.
 * The Core notification service applies organization channel configuration,
 * user channel preferences, queue delivery and deduplication.
 */
class DispatchBannerPublicationNotifications implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;

    public array $backoff = [30, 120, 300];

    public int $timeout = 120;

    public function __construct(
        public readonly int $bannerId,
        public readonly int $organizationId,
        public readonly string $publishedAt,
    ) {}

    public function handle(NotificationService $notifications): void
    {
        $banner = Banner::query()
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->bannerId)
            ->where('status', BannerStatus::PUBLISHED->value)
            ->where('notification_enabled', true)
            ->where('published_at', $this->publishedAt)
            ->first();

        if ($banner === null) {
            return;
        }

        $organization = Organization::query()->find($this->organizationId);
        if ($organization === null) {
            return;
        }

        [$recipients, $chunkColumn] = $this->recipientQuery($banner);
        $recipients->chunkById(250, function ($rows) use ($notifications, $banner, $organization): void {
            $users = User::query()
                ->whereIn('id', $rows->pluck('user_id')->map(static fn ($id): int => (int) $id))
                ->get();

            foreach ($users as $user) {
                $notifications->notifyOnce(
                    organization: $organization,
                    user: $user,
                    event: 'banners.published',
                    title: mb_substr('New banners: '.$banner->title, 0, 255),
                    body: trim(strip_tags((string) $banner->summary)) !== ''
                        ? trim(strip_tags((string) $banner->summary))
                        : 'A new banner article has been published.',
                    dedupeKey: 'banners:'.$banner->id.':publication:'.$banner->published_at->utc()->format('YmdHis'),
                    data: [
                        'banner_id' => $banner->id,
                        'slug' => $banner->slug,
                        'link_type' => $banner->link_type,
                        'link_url' => $banner->link_url,
                        'visibility' => $banner->visibility?->value,
                        'published_at' => $banner->published_at->utc()->toISOString(),
                    ],
                    sourceModule: 'Banners',
                    serviceCategory: 'marketing',
                );
            }
        }, $chunkColumn, 'recipient_id');
    }

    /**
     * Public banner targets all active organization users. Restricted banner uses
     * its publication-time audience snapshot, intersected with current active
     * organization access to match BannerAudienceService::canView().
     */
    private function recipientQuery(Banner $banner): array
    {
        if ($banner->visibility?->value === 'public') {
            return [
                DB::table('organization_memberships')
                    ->where('organization_id', $this->organizationId)
                    ->where('status', 'active')
                    ->selectRaw('id as recipient_id, user_id')
                    ->orderBy('id'),
                'id',
            ];
        }

        return [
            DB::table('banner_audience_snapshots as snapshots')
                ->join('organization_memberships as memberships', 'memberships.user_id', '=', 'snapshots.user_id')
                ->where('snapshots.banner_id', $banner->id)
                ->where('memberships.organization_id', $this->organizationId)
                ->where('memberships.status', 'active')
                ->selectRaw('snapshots.id as recipient_id, snapshots.user_id as user_id')
                ->orderBy('snapshots.id'),
            'snapshots.id',
        ];
    }
}
