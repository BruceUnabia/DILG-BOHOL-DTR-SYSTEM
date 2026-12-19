<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransferPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('hr') === true;
    }

    /** @return array<string,list<mixed>> */
    public function rules(): array
    {
        return [
            'trigger' => ['required', Rule::in(['manual', 'filtered', 'retry'])],
            'employee_id' => ['exclude_unless:trigger,filtered', 'nullable', 'required_without_all:workplace_id,date_from,date_to', 'integer', 'exists:employees,id'],
            'workplace_id' => ['exclude_unless:trigger,filtered', 'nullable', 'integer', 'exists:workplaces,id'],
            'date_from' => ['exclude_unless:trigger,filtered', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['exclude_unless:trigger,filtered', 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), 'after_or_equal:date_from')],
        ];
    }

    /** @return array<string,string> */
    public function messages(): array
    {
        return ['employee_id.required_without_all' => 'Choose an employee, workplace or date for a filtered transfer.'];
    }
}
