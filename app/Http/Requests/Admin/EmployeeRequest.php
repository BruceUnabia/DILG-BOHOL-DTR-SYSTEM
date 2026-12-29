<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class EmployeeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => $this->string('email')->lower()->toString()]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->route('employee') === null && $this->filled('email')) {
            $account = User::query()->whereRaw('lower(email) = ?', [$this->input('email')])->with('employee:id,user_id')->first();
            if ($account !== null) {
                $this->session()->flash('matchingAccount', [
                    'id' => $account->id,
                    'name' => $account->name,
                    'email' => $account->email,
                    'role' => $account->role->label(),
                    'employee_id' => $account->employee?->id,
                    'can_reactivate' => ! $account->is_active && ! $account->isHumanResources(),
                ]);
            }
        }

        parent::failedValidation($validator);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Employee|null $employee */
        $employee = $this->route('employee');
        $attendanceRoles = [UserRole::Employee->value, UserRole::FieldOfficer->value, UserRole::ProgramCoordinator->value];
        $roles = $employee === null
            ? [...$attendanceRoles, UserRole::Admin->value, UserRole::ClusterHead->value, UserRole::ProvincialDirector->value]
            : $attendanceRoles;
        $role = $this->input('role') ?? $employee?->attendanceRole()->value ?? UserRole::Employee->value;

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'role' => ['nullable', Rule::in($roles)],
            'employee_code' => [Rule::requiredIf($employee !== null || in_array($role, $attendanceRoles, true)), 'nullable', 'string', 'max:32', Rule::unique('employees', 'employee_code')->ignore($employee?->id)],
            'email' => [$employee === null ? 'nullable' : 'required', 'email', 'max:255', function (string $attribute, mixed $value, \Closure $fail) use ($employee): void {
                if (is_string($value) && User::query()->whereRaw('lower(email) = ?', [$value])->when($employee?->user_id, fn ($query, $id) => $query->whereKeyNot($id))->exists()) {
                    $fail('An account already uses this email.');
                }
            }],
            'position' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'default_workplace_id' => [
                Rule::requiredIf(in_array($role, [UserRole::Admin->value, UserRole::ClusterHead->value, UserRole::FieldOfficer->value], true)
                    || ($employee === null && $role === UserRole::ProgramCoordinator->value)),
                'nullable', 'integer', Rule::exists('workplaces', 'id'),
            ],
            'is_active' => ['boolean'],
            'password' => [$employee === null ? 'required' : 'nullable', 'string', Password::defaults()],
        ];
    }
}
