<?php

namespace Modules\Banners\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Enums\BannerVisibility;
use Modules\Banners\Http\Requests\StoreBannerRequest;
use Modules\Banners\Http\Requests\UpdateBannerRequest;
use Modules\Banners\Models\Banner;
use Modules\Banners\Services\BannerAudienceService;
use Modules\Banners\Services\BannerPublishingService;
use Modules\Banners\Services\BannerMediaService;
use Modules\Banners\Services\BannerSchedulingService;

class BannerController
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly BannerAudienceService $audiences,
        private readonly BannerPublishingService $publishing,
        private readonly BannerMediaService $media,
        private readonly BannerSchedulingService $scheduling,
    ) {}

    public function publicIndex(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $query = Banner::query()
            ->where('organization_id', $organization->id)
            ->where('status', BannerStatus::PUBLISHED->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(function ($visibility) use ($request, $organization): void {
                $visibility->where('visibility', BannerVisibility::PUBLIC->value);
                if ($request->user()) {
                    $hasOrganizationAccess = $request->user()->organizationMemberships()
                        ->where('organization_id', $organization->id)
                        ->where('status', 'active')
                        ->exists();
                    if ($hasOrganizationAccess) {
                        $visibility->orWhereHas('audienceSnapshots', fn ($q) => $q->where('user_id', $request->user()->id));
                    }
                }
            })
            ->with(['categories', 'media'])
            ->orderByDesc('is_pinned')
            ->orderBy('display_order')
            ->orderByDesc('published_at');

        $paginator = $query->paginate(20);
        $paginator->setCollection($paginator->getCollection()->map(fn (Banner $item) => $this->publicPayload($item)));
        return response()->json($paginator);
    }

    public function publicShow(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);

        abort_unless(
            $banner->status === BannerStatus::PUBLISHED
            && $banner->published_at !== null
            && $banner->published_at->lte(now())
            && $this->audiences->canView($banner, $request->user()?->id),
            404,
        );

        return response()->json($this->publicPayload($banner->load(['categories', 'media'])));
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $query = Banner::query()->where('organization_id', $organization->id)
            ->with(['categories', 'author'])
            ->orderBy('display_order')->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('visibility')) {
            $query->where('visibility', $request->string('visibility')->toString());
        }
        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('title', 'like', $search)->orWhere('summary', 'like', $search));
        }

        return response()->json($query->paginate(25));
    }

    public function show(Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        $banner->load(['categories', 'audiences', 'author:id,name,email', 'media']);
        return response()->json([
            ...$banner->toArray(),
            'media' => $this->media->payload($banner),
        ]);
    }

    public function store(StoreBannerRequest $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validated();
        $categoryIds = $data['category_ids'] ?? [];
        unset($data['category_ids']);

        $this->validateCategories($organization->id, $categoryIds);

        $banner = DB::transaction(function () use ($data, $categoryIds, $organization, $request): Banner {
            $slug = $this->uniqueSlug($organization->id, $data['title']);
            $banner = Banner::query()->create([
                ...$data,
                'organization_id' => $organization->id,
                'author_id' => $request->user()->id,
                'slug' => $slug,
                'status' => BannerStatus::DRAFT->value,
                'display_order' => (int) Banner::query()->where('organization_id', $organization->id)->max('display_order') + 1,
            ]);
            $banner->categories()->sync($categoryIds);
            $banner->revisions()->create([
                'user_id' => $request->user()->id,
                'event' => 'created',
                'snapshot' => $banner->revisionPayload(),
            ]);
            return $banner;
        });

        return response()->json($banner->load('categories'), 201);
    }

    public function update(UpdateBannerRequest $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        $data = $request->validated();
        if ($banner->status === BannerStatus::PUBLISHED && isset($data['visibility']) && $data['visibility'] !== $banner->visibility?->value) {
            throw ValidationException::withMessages(['visibility' => 'Unpublish banner before changing its visibility.']);
        }
        $categoryIds = $data['category_ids'] ?? null;
        unset($data['category_ids']);
        if ($categoryIds !== null) {
            $this->validateCategories($organization->id, $categoryIds);
        }

        DB::transaction(function () use ($banner, $data, $categoryIds, $request): void {
            $before = $banner->revisionPayload();
            if (isset($data['title']) && $data['title'] !== $banner->title) {
                $data['slug'] = $this->uniqueSlug($banner->organization_id, $data['title'], $banner->id);
            }
            $data['last_edited_by'] = $request->user()->id;
            $banner->update($data);
            if (($data['visibility'] ?? null) === BannerVisibility::PUBLIC->value) {
                $banner->audiences()->delete();
            }
            if ($categoryIds !== null) {
                $banner->categories()->sync($categoryIds);
            }
            $banner->revisions()->create([
                'user_id' => $request->user()->id,
                'event' => 'updated',
                'snapshot' => ['before' => $before, 'after' => $banner->fresh()->revisionPayload()],
            ]);
        });

        return response()->json($banner->fresh(['categories', 'audiences']));
    }

    public function replaceAudiences(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        if ($banner->status === BannerStatus::PUBLISHED) {
            throw ValidationException::withMessages(['audiences' => 'Unpublish banner before changing its audience.']);
        }
        $validated = $request->validate([
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*.provider' => ['required', 'string', 'max:60'],
            'audiences.*.type' => ['required', 'string', 'max:60'],
            'audiences.*.id' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->audiences->replaceTargets($banner, $organization, $validated['audiences']);
        $banner->revisions()->create([
            'user_id' => $request->user()->id,
            'event' => 'audiences_updated',
            'snapshot' => ['audiences' => $banner->fresh('audiences')->audiences->toArray()],
        ]);

        return response()->json($banner->fresh('audiences'));
    }

    public function publish(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        return response()->json($this->publishing->publish($banner, $organization, $request->user()->id));
    }

    public function schedule(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        $data = $request->validate([
            'scheduled_at' => ['required', 'string', 'date_format:Y-m-d\TH:i'],
        ]);

        $scheduled = $this->scheduling->schedule(
            $banner,
            $organization,
            $data['scheduled_at'],
            (int) $request->user()->id,
        );

        return response()->json([
            'message' => 'Banners publication scheduled successfully.',
            'banner' => $scheduled,
            'scheduled_at_local' => $scheduled->scheduled_at?->copy()->setTimezone($organization->timezone ?: config('app.timezone'))->format('Y-m-d\TH:i'),
            'timezone' => $organization->timezone ?: config('app.timezone'),
        ]);
    }

    public function cancelSchedule(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);

        return response()->json([
            'message' => 'Banners publication schedule cancelled.',
            'banner' => $this->scheduling->cancel($banner, $organization, (int) $request->user()->id),
        ]);
    }

    public function audienceProviders(): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $registry = app(\Modules\Banners\Services\BannerAudienceProviderRegistry::class);
        $modules = app(\Modules\Core\Services\OrganizationModuleService::class);

        $available = collect($registry->providers())
            ->filter(fn ($provider) => $provider->requiredModule() === null || $modules->isEnabled($organization, $provider->requiredModule()))
            ->map(fn ($provider) => ['provider' => $provider->providerKey(), 'types' => $provider->audienceTypes()])
            ->values();

        return response()->json($available);
    }

    public function unpublish(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        abort_unless($banner->status === BannerStatus::PUBLISHED, 409, 'Only published banner can be unpublished.');
        $banner->update([
            'status' => BannerStatus::DRAFT->value,
            'published_at' => null,
            'scheduled_at' => null,
            'published_by' => null,
            'last_edited_by' => $request->user()->id,
        ]);
        $banner->revisions()->create(['user_id' => $request->user()->id, 'event' => 'unpublished', 'snapshot' => $banner->revisionPayload()]);
        return response()->json($banner->fresh());
    }

    public function restoreArchived(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        abort_unless($banner->status === BannerStatus::ARCHIVED, 409, 'Only archived banner can be restored.');
        $banner->update(['status' => BannerStatus::DRAFT->value, 'last_edited_by' => $request->user()->id]);
        $banner->revisions()->create(['user_id' => $request->user()->id, 'event' => 'restored_from_archive', 'snapshot' => $banner->revisionPayload()]);
        return response()->json($banner->fresh());
    }

    public function revisions(Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        return response()->json($banner->revisions()->with('user:id,name')->latest('id')->paginate(30));
    }

    public function pin(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        $data = $request->validate(['is_pinned' => ['required', 'boolean']]);
        $banner->update(['is_pinned' => $data['is_pinned'], 'last_edited_by' => $request->user()->id]);
        $banner->revisions()->create(['user_id' => $request->user()->id, 'event' => $data['is_pinned'] ? 'pinned' : 'unpinned', 'snapshot' => $banner->revisionPayload()]);
        return response()->json($banner->fresh());
    }

    public function reorder(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validate(['banner_ids' => ['required', 'array', 'min:1'], 'banner_ids.*' => ['required', 'integer', 'distinct']]);
        $ids = array_map('intval', $data['banner_ids']);
        $count = Banner::query()->where('organization_id', $organization->id)->count();
        $matched = Banner::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->count();
        if ($matched !== count($ids) || $count !== count($ids)) {
            throw ValidationException::withMessages(['banner_ids' => 'Provide every non-deleted banner ID for this organization exactly once.']);
        }
        DB::transaction(function () use ($ids, $organization): void {
            foreach ($ids as $position => $id) {
                Banner::query()->where('organization_id', $organization->id)->whereKey($id)->update(['display_order' => $position + 1]);
            }
        });
        return response()->json(['message' => 'Banner ordering updated.']);
    }

    public function archive(Request $request, Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        $banner->update(['status' => BannerStatus::ARCHIVED->value, 'last_edited_by' => $request->user()->id]);
        $banner->revisions()->create(['user_id' => $request->user()->id, 'event' => 'archived', 'snapshot' => $banner->revisionPayload()]);
        return response()->json($banner->fresh());
    }

    public function destroy(Banner $banner): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationBanner($banner, $organization->id);
        $banner->delete();
        return response()->json([], 204);
    }

    private function publicPayload(Banner $banner): array
    {
        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'slug' => $banner->slug,
            'summary' => $banner->summary,
            'link_type' => $banner->link_type,
            'link_url' => $banner->link_url,
            'published_at' => $banner->published_at,
            'is_pinned' => $banner->is_pinned,
            'media' => $this->media->payload($banner),
            'categories' => $banner->categories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])->values(),
        ];
    }

    private function ensureOrganizationBanner(Banner $banner, int $organizationId): void
    {
        abort_unless((int) $banner->organization_id === $organizationId, 404);
    }

    private function validateCategories(int $organizationId, array $categoryIds): void
    {
        if ($categoryIds === []) return;
        $count = DB::table('banner_categories')->where('organization_id', $organizationId)->where('is_active', true)->whereIn('id', $categoryIds)->count();
        if ($count !== count(array_unique($categoryIds))) {
            throw ValidationException::withMessages(['category_ids' => 'One or more categories are invalid for this organization.']);
        }
    }

    private function uniqueSlug(int $organizationId, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'banner';
        $slug = $base;
        $suffix = 2;
        while (Banner::withTrashed()->where('organization_id', $organizationId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
