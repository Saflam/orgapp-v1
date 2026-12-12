<?php

namespace Modules\Banners\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBannerImagesRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'image' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
                'dimensions:max_width=6000,max_height=6000',
            ],
        ];
    }
}
