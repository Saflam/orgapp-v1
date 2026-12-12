<?php

namespace Modules\Banners\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBannerRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:220'],
            'summary' => ['nullable', 'string', 'max:500'],
            'link_type' => ['required', Rule::in(['internal', 'external'])],
            'link_url' => ['required', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                $type = $this->input('link_type');
                if ($type === 'external') {
                    if (! filter_var($value, FILTER_VALIDATE_URL) || strtolower((string) parse_url($value, PHP_URL_SCHEME)) !== 'https') {
                        $fail('External banner links must be valid HTTPS URLs.');
                    }
                    return;
                }
                if ($type === 'internal' && (! is_string($value) || ! str_starts_with($value, '/') || str_starts_with($value, '//') || preg_match('/\\s/', $value))) {
                    $fail('Internal banner links must be site-relative paths beginning with a single slash.');
                }
            }],
            'visibility' => ['required', Rule::in(['public', 'restricted'])],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'distinct'],
            'seo_title' => ['nullable', 'string', 'max:220'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'notification_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
