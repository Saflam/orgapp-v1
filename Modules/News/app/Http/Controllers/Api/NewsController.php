<?php

namespace Modules\News\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\News\Enums\NewsStatus;
use Modules\News\Enums\NewsVisibility;
use Modules\News\Http\Requests\StoreNewsRequest;
use Modules\News\Http\Requests\UpdateNewsRequest;
use Modules\News\Models\News;
use Modules\News\Services\NewsAudienceService;
use Modules\News\Services\NewsPublishingService;
use Modules\News\Services\NewsMediaService;
use Modules\News\Services\NewsSchedulingService;

class NewsController
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly NewsAudienceService $audiences,
        private readonly NewsPublishingService $publishing,
        private readonly NewsMediaService $media,
        private readonly NewsSchedulingService $scheduling,
    ) {}

    public function publicIndex(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $query = News::query()
            ->where('organization_id', $organization->id)
            ->where('status', NewsStatus::PUBLISHED->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(function ($visibility) use ($request, $organization): void {
                $visibility->where('visibility', NewsVisibility::PUBLIC->value);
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
            ->orderByDesc('published_at');

        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);
        $paginator = $query->paginate($perPage);
        $paginator->setCollection($paginator->getCollection()->map(fn (News $item) => $this->publicPayload($item)));
        return response()->json($paginator);
    }

    public function publicShow(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);

        abort_unless(
            $news->status === NewsStatus::PUBLISHED
            && $news->published_at !== null
            && $news->published_at->lte(now())
            && $this->audiences->canView($news, $request->user()?->id),
            404,
        );

        return response()->json($this->publicPayload($news->load(['categories', 'media'])));
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $query = News::query()->where('organization_id', $organization->id)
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

    public function show(News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        $news->load(['categories', 'audiences', 'author:id,name,email', 'media']);
        return response()->json([
            ...$news->toArray(),
            'media' => $this->media->payload($news),
        ]);
    }

    public function store(StoreNewsRequest $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validated();
        $categoryIds = $data['category_ids'] ?? [];
        unset($data['category_ids']);

        $this->validateCategories($organization->id, $categoryIds);

        $news = DB::transaction(function () use ($data, $categoryIds, $organization, $request): News {
            $slug = $this->uniqueSlug($organization->id, $data['title']);
            $news = News::query()->create([
                ...$data,
                'organization_id' => $organization->id,
                'author_id' => $request->user()->id,
                'slug' => $slug,
                'status' => NewsStatus::DRAFT->value,
                'display_order' => (int) News::query()->where('organization_id', $organization->id)->max('display_order') + 1,
            ]);
            $news->categories()->sync($categoryIds);
            $news->revisions()->create([
                'user_id' => $request->user()->id,
                'event' => 'created',
                'snapshot' => $news->revisionPayload(),
            ]);
            return $news;
        });

        return response()->json($news->load('categories'), 201);
    }

    public function update(UpdateNewsRequest $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        $data = $request->validated();
        if ($news->status === NewsStatus::PUBLISHED && isset($data['visibility']) && $data['visibility'] !== $news->visibility?->value) {
            throw ValidationException::withMessages(['visibility' => 'Unpublish news before changing its visibility.']);
        }
        $categoryIds = $data['category_ids'] ?? null;
        unset($data['category_ids']);
        if ($categoryIds !== null) {
            $this->validateCategories($organization->id, $categoryIds);
        }

        DB::transaction(function () use ($news, $data, $categoryIds, $request): void {
            $before = $news->revisionPayload();
            if (isset($data['title']) && $data['title'] !== $news->title) {
                $data['slug'] = $this->uniqueSlug($news->organization_id, $data['title'], $news->id);
            }
            $data['last_edited_by'] = $request->user()->id;
            $news->update($data);
            if (($data['visibility'] ?? null) === NewsVisibility::PUBLIC->value) {
                $news->audiences()->delete();
            }
            if ($categoryIds !== null) {
                $news->categories()->sync($categoryIds);
            }
            $news->revisions()->create([
                'user_id' => $request->user()->id,
                'event' => 'updated',
                'snapshot' => ['before' => $before, 'after' => $news->fresh()->revisionPayload()],
            ]);
        });

        return response()->json($news->fresh(['categories', 'audiences']));
    }

    public function replaceAudiences(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        if ($news->status === NewsStatus::PUBLISHED) {
            throw ValidationException::withMessages(['audiences' => 'Unpublish news before changing its audience.']);
        }
        $validated = $request->validate([
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*.provider' => ['required', 'string', 'max:60'],
            'audiences.*.type' => ['required', 'string', 'max:60'],
            'audiences.*.id' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->audiences->replaceTargets($news, $organization, $validated['audiences']);
        $news->revisions()->create([
            'user_id' => $request->user()->id,
            'event' => 'audiences_updated',
            'snapshot' => ['audiences' => $news->fresh('audiences')->audiences->toArray()],
        ]);

        return response()->json($news->fresh('audiences'));
    }

    public function publish(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        return response()->json($this->publishing->publish($news, $organization, $request->user()->id));
    }

    public function schedule(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        $data = $request->validate([
            'scheduled_at' => ['required', 'string', 'date_format:Y-m-d\TH:i'],
        ]);

        $scheduled = $this->scheduling->schedule(
            $news,
            $organization,
            $data['scheduled_at'],
            (int) $request->user()->id,
        );

        return response()->json([
            'message' => 'News publication scheduled successfully.',
            'news' => $scheduled,
            'scheduled_at_local' => $scheduled->scheduled_at?->copy()->setTimezone($organization->timezone ?: config('app.timezone'))->format('Y-m-d\TH:i'),
            'timezone' => $organization->timezone ?: config('app.timezone'),
        ]);
    }

    public function cancelSchedule(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);

        return response()->json([
            'message' => 'News publication schedule cancelled.',
            'news' => $this->scheduling->cancel($news, $organization, (int) $request->user()->id),
        ]);
    }

    public function audienceProviders(): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $registry = app(\Modules\News\Services\NewsAudienceProviderRegistry::class);
        $modules = app(\Modules\Core\Services\OrganizationModuleService::class);

        $available = collect($registry->providers())
            ->filter(fn ($provider) => $provider->requiredModule() === null || $modules->isEnabled($organization, $provider->requiredModule()))
            ->map(fn ($provider) => ['provider' => $provider->providerKey(), 'types' => $provider->audienceTypes()])
            ->values();

        return response()->json($available);
    }

    public function unpublish(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        abort_unless($news->status === NewsStatus::PUBLISHED, 409, 'Only published news can be unpublished.');
        $news->update([
            'status' => NewsStatus::DRAFT->value,
            'published_at' => null,
            'scheduled_at' => null,
            'published_by' => null,
            'last_edited_by' => $request->user()->id,
        ]);
        $news->revisions()->create(['user_id' => $request->user()->id, 'event' => 'unpublished', 'snapshot' => $news->revisionPayload()]);
        return response()->json($news->fresh());
    }

    public function restoreArchived(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        abort_unless($news->status === NewsStatus::ARCHIVED, 409, 'Only archived news can be restored.');
        $news->update(['status' => NewsStatus::DRAFT->value, 'last_edited_by' => $request->user()->id]);
        $news->revisions()->create(['user_id' => $request->user()->id, 'event' => 'restored_from_archive', 'snapshot' => $news->revisionPayload()]);
        return response()->json($news->fresh());
    }

    public function revisions(News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        return response()->json($news->revisions()->with('user:id,name')->latest('id')->paginate(30));
    }

    public function pin(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        $data = $request->validate(['is_pinned' => ['required', 'boolean']]);
        $news->update(['is_pinned' => $data['is_pinned'], 'last_edited_by' => $request->user()->id]);
        $news->revisions()->create(['user_id' => $request->user()->id, 'event' => $data['is_pinned'] ? 'pinned' : 'unpinned', 'snapshot' => $news->revisionPayload()]);
        return response()->json($news->fresh());
    }

    public function reorder(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validate(['news_ids' => ['required', 'array', 'min:1'], 'news_ids.*' => ['required', 'integer', 'distinct']]);
        $ids = array_map('intval', $data['news_ids']);
        $count = News::query()->where('organization_id', $organization->id)->count();
        $matched = News::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->count();
        if ($matched !== count($ids) || $count !== count($ids)) {
            throw ValidationException::withMessages(['news_ids' => 'Provide every non-deleted news ID for this organization exactly once.']);
        }
        DB::transaction(function () use ($ids, $organization): void {
            foreach ($ids as $position => $id) {
                News::query()->where('organization_id', $organization->id)->whereKey($id)->update(['display_order' => $position + 1]);
            }
        });
        return response()->json(['message' => 'News ordering updated.']);
    }

    public function archive(Request $request, News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        $news->update(['status' => NewsStatus::ARCHIVED->value, 'last_edited_by' => $request->user()->id]);
        $news->revisions()->create(['user_id' => $request->user()->id, 'event' => 'archived', 'snapshot' => $news->revisionPayload()]);
        return response()->json($news->fresh());
    }

    public function destroy(News $news): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationNews($news, $organization->id);
        $news->delete();
        return response()->json([], 204);
    }

    private function publicPayload(News $news): array
    {
        return [
            'id' => $news->id,
            'title' => $news->title,
            'slug' => $news->slug,
            'summary' => $news->summary,
            'content_html' => $news->content_html,
            'publishing_location' => $news->publishing_location,
            'published_at' => $news->published_at,
            'is_pinned' => $news->is_pinned,
            'media' => $this->media->payload($news),
            'categories' => $news->categories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])->values(),
        ];
    }

    private function ensureOrganizationNews(News $news, int $organizationId): void
    {
        abort_unless((int) $news->organization_id === $organizationId, 404);
    }

    private function validateCategories(int $organizationId, array $categoryIds): void
    {
        if ($categoryIds === []) return;
        $count = DB::table('news_categories')->where('organization_id', $organizationId)->where('is_active', true)->whereIn('id', $categoryIds)->count();
        if ($count !== count(array_unique($categoryIds))) {
            throw ValidationException::withMessages(['category_ids' => 'One or more categories are invalid for this organization.']);
        }
    }

    private function uniqueSlug(int $organizationId, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'news';
        $slug = $base;
        $suffix = 2;
        while (News::withTrashed()->where('organization_id', $organizationId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
