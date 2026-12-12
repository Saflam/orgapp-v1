<?php

namespace Modules\Articles\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Enums\ArticleVisibility;
use Modules\Articles\Http\Requests\StoreArticleRequest;
use Modules\Articles\Http\Requests\UpdateArticleRequest;
use Modules\Articles\Models\Article;
use Modules\Articles\Services\ArticleAudienceService;
use Modules\Articles\Services\ArticlePublishingService;
use Modules\Articles\Services\ArticleMediaService;
use Modules\Articles\Services\ArticleSchedulingService;

class ArticleController
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly ArticleAudienceService $audiences,
        private readonly ArticlePublishingService $publishing,
        private readonly ArticleMediaService $media,
        private readonly ArticleSchedulingService $scheduling,
    ) {}

    public function publicIndex(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $query = Article::query()
            ->where('organization_id', $organization->id)
            ->where('status', ArticleStatus::PUBLISHED->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(function ($visibility) use ($request, $organization): void {
                $visibility->where('visibility', ArticleVisibility::PUBLIC->value);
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

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('title', 'like', $search)->orWhere('title_english', 'like', $search));
        }

        $paginator = $query->paginate(20);
        $paginator->setCollection($paginator->getCollection()->map(fn (Article $item) => $this->publicPayload($item)));
        return response()->json($paginator);
    }

    public function publicShow(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);

        abort_unless(
            $article->status === ArticleStatus::PUBLISHED
            && $article->published_at !== null
            && $article->published_at->lte(now())
            && $this->audiences->canView($article, $request->user()?->id),
            404,
        );

        return response()->json($this->publicPayload($article->load(['categories', 'media'])));
    }

    public function index(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $query = Article::query()->where('organization_id', $organization->id)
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
            $query->where(fn ($q) => $q->where('title', 'like', $search)->orWhere('title_english', 'like', $search));
        }

        return response()->json($query->paginate(25));
    }

    public function show(Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        $article->load(['categories', 'audiences', 'author:id,name,email', 'media']);
        return response()->json([
            ...$article->toArray(),
            'media' => $this->media->payload($article),
        ]);
    }

    public function store(StoreArticleRequest $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validated();
        $categoryIds = $data['category_ids'] ?? [];
        unset($data['category_ids']);

        $this->validateCategories($organization->id, $categoryIds);

        $article = DB::transaction(function () use ($data, $categoryIds, $organization, $request): Article {
            $slug = $this->uniqueSlug($organization->id, $data['title_english']);
            $article = Article::query()->create([
                ...$data,
                'organization_id' => $organization->id,
                'author_id' => $request->user()->id,
                'slug' => $slug,
                'status' => ArticleStatus::DRAFT->value,
                'display_order' => (int) Article::query()->where('organization_id', $organization->id)->max('display_order') + 1,
            ]);
            $article->categories()->sync($categoryIds);
            $article->revisions()->create([
                'user_id' => $request->user()->id,
                'event' => 'created',
                'snapshot' => $article->revisionPayload(),
            ]);
            return $article;
        });

        return response()->json($article->load('categories'), 201);
    }

    public function update(UpdateArticleRequest $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        $data = $request->validated();
        if ($article->status === ArticleStatus::PUBLISHED && isset($data['visibility']) && $data['visibility'] !== $article->visibility?->value) {
            throw ValidationException::withMessages(['visibility' => 'Unpublish article before changing its visibility.']);
        }
        $categoryIds = $data['category_ids'] ?? null;
        unset($data['category_ids']);
        if ($categoryIds !== null) {
            $this->validateCategories($organization->id, $categoryIds);
        }

        DB::transaction(function () use ($article, $data, $categoryIds, $request): void {
            $before = $article->revisionPayload();
            if (isset($data['title_english']) && $data['title_english'] !== $article->title_english) {
                $data['slug'] = $this->uniqueSlug($article->organization_id, $data['title_english'], $article->id);
            }
            $data['last_edited_by'] = $request->user()->id;
            $article->update($data);
            if (($data['visibility'] ?? null) === ArticleVisibility::PUBLIC->value) {
                $article->audiences()->delete();
            }
            if ($categoryIds !== null) {
                $article->categories()->sync($categoryIds);
            }
            $article->revisions()->create([
                'user_id' => $request->user()->id,
                'event' => 'updated',
                'snapshot' => ['before' => $before, 'after' => $article->fresh()->revisionPayload()],
            ]);
        });

        return response()->json($article->fresh(['categories', 'audiences']));
    }

    public function replaceAudiences(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        if ($article->status === ArticleStatus::PUBLISHED) {
            throw ValidationException::withMessages(['audiences' => 'Unpublish article before changing its audience.']);
        }
        $validated = $request->validate([
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*.provider' => ['required', 'string', 'max:60'],
            'audiences.*.type' => ['required', 'string', 'max:60'],
            'audiences.*.id' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->audiences->replaceTargets($article, $organization, $validated['audiences']);
        $article->revisions()->create([
            'user_id' => $request->user()->id,
            'event' => 'audiences_updated',
            'snapshot' => ['audiences' => $article->fresh('audiences')->audiences->toArray()],
        ]);

        return response()->json($article->fresh('audiences'));
    }

    public function publish(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        return response()->json($this->publishing->publish($article, $organization, $request->user()->id));
    }

    public function schedule(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        $data = $request->validate([
            'scheduled_at' => ['required', 'string', 'date_format:Y-m-d\TH:i'],
        ]);

        $scheduled = $this->scheduling->schedule(
            $article,
            $organization,
            $data['scheduled_at'],
            (int) $request->user()->id,
        );

        return response()->json([
            'message' => 'Article publication scheduled successfully.',
            'article' => $scheduled,
            'scheduled_at_local' => $scheduled->scheduled_at?->copy()->setTimezone($organization->timezone ?: config('app.timezone'))->format('Y-m-d\TH:i'),
            'timezone' => $organization->timezone ?: config('app.timezone'),
        ]);
    }

    public function cancelSchedule(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);

        return response()->json([
            'message' => 'Article publication schedule cancelled.',
            'article' => $this->scheduling->cancel($article, $organization, (int) $request->user()->id),
        ]);
    }

    public function audienceProviders(): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $registry = app(\Modules\Articles\Services\ArticleAudienceProviderRegistry::class);
        $modules = app(\Modules\Core\Services\OrganizationModuleService::class);

        $available = collect($registry->providers())
            ->filter(fn ($provider) => $provider->requiredModule() === null || $modules->isEnabled($organization, $provider->requiredModule()))
            ->map(fn ($provider) => ['provider' => $provider->providerKey(), 'types' => $provider->audienceTypes()])
            ->values();

        return response()->json($available);
    }

    public function unpublish(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        abort_unless($article->status === ArticleStatus::PUBLISHED, 409, 'Only published article can be unpublished.');
        $article->update([
            'status' => ArticleStatus::DRAFT->value,
            'published_at' => null,
            'scheduled_at' => null,
            'published_by' => null,
            'last_edited_by' => $request->user()->id,
        ]);
        $article->revisions()->create(['user_id' => $request->user()->id, 'event' => 'unpublished', 'snapshot' => $article->revisionPayload()]);
        return response()->json($article->fresh());
    }

    public function restoreArchived(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        abort_unless($article->status === ArticleStatus::ARCHIVED, 409, 'Only archived article can be restored.');
        $article->update(['status' => ArticleStatus::DRAFT->value, 'last_edited_by' => $request->user()->id]);
        $article->revisions()->create(['user_id' => $request->user()->id, 'event' => 'restored_from_archive', 'snapshot' => $article->revisionPayload()]);
        return response()->json($article->fresh());
    }

    public function revisions(Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        return response()->json($article->revisions()->with('user:id,name')->latest('id')->paginate(30));
    }

    public function pin(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        $data = $request->validate(['is_pinned' => ['required', 'boolean']]);
        $article->update(['is_pinned' => $data['is_pinned'], 'last_edited_by' => $request->user()->id]);
        $article->revisions()->create(['user_id' => $request->user()->id, 'event' => $data['is_pinned'] ? 'pinned' : 'unpinned', 'snapshot' => $article->revisionPayload()]);
        return response()->json($article->fresh());
    }

    public function reorder(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validate(['article_ids' => ['required', 'array', 'min:1'], 'article_ids.*' => ['required', 'integer', 'distinct']]);
        $ids = array_map('intval', $data['article_ids']);
        $count = Article::query()->where('organization_id', $organization->id)->count();
        $matched = Article::query()->where('organization_id', $organization->id)->whereIn('id', $ids)->count();
        if ($matched !== count($ids) || $count !== count($ids)) {
            throw ValidationException::withMessages(['article_ids' => 'Provide every non-deleted article ID for this organization exactly once.']);
        }
        DB::transaction(function () use ($ids, $organization): void {
            foreach ($ids as $position => $id) {
                Article::query()->where('organization_id', $organization->id)->whereKey($id)->update(['display_order' => $position + 1]);
            }
        });
        return response()->json(['message' => 'Article ordering updated.']);
    }

    public function archive(Request $request, Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        $article->update(['status' => ArticleStatus::ARCHIVED->value, 'last_edited_by' => $request->user()->id]);
        $article->revisions()->create(['user_id' => $request->user()->id, 'event' => 'archived', 'snapshot' => $article->revisionPayload()]);
        return response()->json($article->fresh());
    }

    public function destroy(Article $article): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $this->ensureOrganizationArticle($article, $organization->id);
        $article->delete();
        return response()->json([], 204);
    }

    private function publicPayload(Article $article): array
    {
        return [
            'id' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'title_english' => $article->title_english,
            'content_html' => $article->content_html,
            'published_at' => $article->published_at,
            'is_pinned' => $article->is_pinned,
            'media' => $this->media->payload($article),
            'categories' => $article->categories->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])->values(),
        ];
    }

    private function ensureOrganizationArticle(Article $article, int $organizationId): void
    {
        abort_unless((int) $article->organization_id === $organizationId, 404);
    }

    private function validateCategories(int $organizationId, array $categoryIds): void
    {
        if ($categoryIds === []) return;
        $count = DB::table('article_categories')->where('organization_id', $organizationId)->where('is_active', true)->whereIn('id', $categoryIds)->count();
        if ($count !== count(array_unique($categoryIds))) {
            throw ValidationException::withMessages(['category_ids' => 'One or more categories are invalid for this organization.']);
        }
    }

    private function uniqueSlug(int $organizationId, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'article';
        $slug = $base;
        $suffix = 2;
        while (Article::withTrashed()->where('organization_id', $organizationId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
