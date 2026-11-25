<?php

namespace App\Services\Attendance;

use App\Enums\AccessCodeUseResult;
use App\Models\AccessCode;

final readonly class AccessCodeRedemption
{
    public function __construct(
        public AccessCodeUseResult $result,
        public ?AccessCode $accessCode,
    ) {}

    public function accepted(): bool
    {
        return $this->result === AccessCodeUseResult::Accepted && $this->accessCode !== null;
    }
}
