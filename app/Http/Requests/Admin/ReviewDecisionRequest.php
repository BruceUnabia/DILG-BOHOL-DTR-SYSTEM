<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReviewDecisionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reviewer = $this->user();
        $decisions = match (true) {
            $reviewer->isHumanResources() => 'in:approve,reject,return',
            default => 'in:approve,reject',
        };

        return [
            'decision' => ['required', $decisions],
            'rejection_reason' => ['exclude_unless:decision,reject', 'required', 'string', 'max:255'],
            'notes' => ['required_if:decision,return', 'nullable', 'string', 'max:255'],
        ];
    }

    public function approved(): bool
    {
        return $this->input('decision') === 'approve';
    }
}
