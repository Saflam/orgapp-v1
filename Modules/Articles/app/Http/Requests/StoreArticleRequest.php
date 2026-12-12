<?php

namespace Modules\Articles\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Articles\Enums\ArticleVisibility;

class StoreArticleRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:220'],
            'title_english' => ['required', 'string', 'max:220'],
            'content_html' => ['required', 'string'],
            'visibility' => ['required', Rule::in(array_map(fn (ArticleVisibility $visibility) => $visibility->value, ArticleVisibility::cases()))],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'distinct'],
            'seo_title' => ['nullable', 'string', 'max:220'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'notification_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
