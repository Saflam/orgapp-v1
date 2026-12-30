<?php

namespace Modules\Committee\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCommitteeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'committee_type_id' => ['required', 'integer', Rule::exists('committee_types', 'id')->where('organization_id', $this->route('organization')->id)],
            'kind' => ['required', Rule::in(['recurring', 'temporary'])],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('organization_id', $this->route('organization')->id)],
            'parent_committee_id' => ['nullable', 'integer', Rule::exists('committees', 'id')->where('organization_id', $this->route('organization')->id)],
        ];
    }
}
