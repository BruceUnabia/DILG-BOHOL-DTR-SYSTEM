<?php

namespace App\Http\Requests\Attendance;

use App\Services\Attendance\OutsideWorkAttachments;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOutsideWorkAttachmentsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return OutsideWorkAttachments::rules() + [
            'attachment_version' => ['required', 'string', 'size:64'],
            'keep_attachment_ids' => ['sometimes', 'array', 'max:3'],
            'keep_attachment_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
