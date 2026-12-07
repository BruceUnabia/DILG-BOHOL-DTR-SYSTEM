<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Employee|null $employee */
        $employee = $this->route('employee');

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'role' => [$employee === null ? 'nullable' : 'prohibited', Rule::in([UserRole::Employee->value, UserRole::Admin->value, UserRole::ProvincialDirector->value])],
            'employee_code' => [Rule::requiredIf($employee !== null || in_array($this->input('role'), [null, UserRole::Employee->value], true)), 'nullable', 'string', 'max:32', Rule::unique('employees', 'employee_code')->ignore($employee?->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee?->user_id)],
            'position' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'default_workplace_id' => ['required_if:role,admin', 'nullable', 'integer', Rule::exists('workplaces', 'id')],
            'is_active' => ['boolean'],
            'password' => [$employee === null ? 'required' : 'nullable', 'string', Password::defaults()],
        ];
    }
}
