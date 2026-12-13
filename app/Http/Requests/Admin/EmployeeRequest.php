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

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'role' => [$employee === null ? 'nullable' : 'prohibited', Rule::in([UserRole::Employee->value, UserRole::Admin->value, UserRole::ProvincialDirector->value])],
            'employee_code' => [Rule::requiredIf($employee !== null || in_array($this->input('role'), [null, UserRole::Employee->value], true)), 'nullable', 'string', 'max:32', Rule::unique('employees', 'employee_code')->ignore($employee?->id)],
            'email' => [$employee === null ? 'nullable' : 'required', 'email', 'max:255', function (string $attribute, mixed $value, \Closure $fail) use ($employee): void {
                if (is_string($value) && User::query()->whereRaw('lower(email) = ?', [$value])->when($employee?->user_id, fn ($query, $id) => $query->whereKeyNot($id))->exists()) {
                    $fail('An account already uses this email.');
                }
            }],
            'position' => ['nullable', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'default_workplace_id' => ['required_if:role,admin', 'nullable', 'integer', Rule::exists('workplaces', 'id')],
            'is_active' => ['boolean'],
            'password' => [$employee === null ? 'required' : 'nullable', 'string', Password::defaults()],
        ];
    }
}
