<?php

namespace Modules\News\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\News\Enums\NewsVisibility;

class StoreNewsRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:220'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'content_html' => ['required', 'string'],
            'publishing_location' => ['nullable', 'string', 'max:180'],
            'visibility' => ['required', Rule::in(array_map(fn (NewsVisibility $visibility) => $visibility->value, NewsVisibility::cases()))],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'distinct'],
            'seo_title' => ['nullable', 'string', 'max:220'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'notification_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
