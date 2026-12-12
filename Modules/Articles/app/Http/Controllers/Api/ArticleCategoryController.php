<?php

namespace Modules\Articles\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Articles\Models\ArticleCategory;

class ArticleCategoryController
{
    public function __construct(private readonly CurrentOrganization $currentOrganization) {}

    public function index(): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        return response()->json(ArticleCategory::query()->where('organization_id', $organization->id)->orderBy('display_order')->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        $slug = $this->uniqueSlug($organization->id, $data['name']);
        $category = ArticleCategory::query()->create([
            ...$data,
            'organization_id' => $organization->id,
            'slug' => $slug,
        ]);
        return response()->json($category, 201);
    }

    public function update(Request $request, ArticleCategory $category): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        abort_unless((int) $category->organization_id === $organization->id, 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        if (isset($data['name']) && $data['name'] !== $category->name) {
            $data['slug'] = $this->uniqueSlug($organization->id, $data['name'], $category->id);
        }
        $category->update($data);
        return response()->json($category->fresh());
    }

    public function destroy(ArticleCategory $category): JsonResponse
    {
        $organization = $this->currentOrganization->get();
        abort_unless((int) $category->organization_id === $organization->id, 404);
        abort_if($category->articles()->exists(), 409, 'A category assigned to article cannot be deleted.');
        $category->delete();
        return response()->json([], 204);
    }

    private function uniqueSlug(int $organizationId, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;
        while (ArticleCategory::query()->where('organization_id', $organizationId)->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
