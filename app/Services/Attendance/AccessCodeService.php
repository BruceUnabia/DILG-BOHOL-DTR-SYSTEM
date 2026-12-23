<?php

namespace App\Services\Attendance;

use App\Enums\AccessCodeUseResult;
use App\Models\AccessCode;
use App\Models\AccessCodeRequest;
use App\Models\AccessCodeUse;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessCodeService
{
    /**
     * Characters used for the short manual-entry code. Ambiguous characters (0/O, 1/I/L) are excluded.
     */
    private const SHORT_CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const SHORT_CODE_LENGTH = 8;

    public function generate(AccessCodeRequest $ticket, User $creator): AccessCode
    {
        return AccessCode::create([
            'workplace_id' => $ticket->workplace_id,
            'token' => $this->uniqueValue('token', fn () => Str::random(48)),
            'code' => $this->uniqueValue('code', fn () => $this->randomShortCode()),
            'label' => 'Request #'.$ticket->id,
            'created_by' => $creator->id,
            'expires_at' => now()->addHours(config()->integer('dtr.access_code_ttl_hours')),
        ]);
    }

    public function permanent(Workplace $workplace, User $creator): AccessCode
    {
        return AccessCode::query()->firstOrCreate(
            ['permanent_workplace_id' => $workplace->id],
            [
                'workplace_id' => $workplace->id,
                'token' => $this->uniqueValue('token', fn () => Str::random(48)),
                'code' => $this->uniqueValue('code', fn () => $this->randomShortCode()),
                'label' => 'Permanent workplace QR',
                'created_by' => $creator->id,
            ],
        );
    }

    /**
     * Validate a scanned QR payload or typed code and log the attempt.
     *
     * Printed QR URLs and tokens use a permanent workplace code. The short code is a manual fallback.
     */
    public function redeem(string $submittedValue, Employee $employee, Request $request): AccessCodeRedemption
    {
        return DB::transaction(fn () => $this->validateAndRecord($submittedValue, $employee, $request));
    }

    private function validateAndRecord(string $submittedValue, Employee $employee, Request $request): AccessCodeRedemption
    {
        $normalized = $this->normalize($submittedValue);
        $scanned = $request->boolean('scanned') || str_contains($submittedValue, '://')
            || strlen($normalized) > self::SHORT_CODE_LENGTH;

        $accessCode = $normalized === ''
            ? null
            : AccessCode::query()
                ->with('workplace')
                ->when($scanned,
                    fn (Builder $query) => $query->whereNotNull('permanent_workplace_id')->where('token', $normalized),
                    fn (Builder $query) => $query->whereNull('permanent_workplace_id')->where('code', Str::upper($normalized)))
                ->lockForUpdate()->first();

        $result = match (true) {
            $accessCode === null => AccessCodeUseResult::Invalid,
            ! $accessCode->belongsToEmployee($employee) => AccessCodeUseResult::Invalid,
            $accessCode->isRevoked() => AccessCodeUseResult::Revoked,
            ! $scanned && $accessCode->use_count > 0 => AccessCodeUseResult::Used,
            $accessCode->isExpired() => AccessCodeUseResult::Expired,
            ! $accessCode->workplace->is_active => AccessCodeUseResult::WorkplaceInactive,
            default => AccessCodeUseResult::Accepted,
        };

        AccessCodeUse::create([
            'access_code_id' => $accessCode?->id,
            'employee_id' => $employee->id,
            'user_id' => $employee->user_id,
            'submitted_value' => $scanned ? '[QR]' : '[manual]',
            'result' => $result,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        if ($scanned && $result === AccessCodeUseResult::Accepted) {
            $accessCode->increment('use_count', 1, ['last_used_at' => now()]);
        }

        return new AccessCodeRedemption($result, $result === AccessCodeUseResult::Accepted ? $accessCode : null);
    }

    /**
     * Revoke a code so it can no longer unlock attendance.
     */
    public function revoke(AccessCode $accessCode, User $revoker): void
    {
        if ($accessCode->isRevoked()) {
            return;
        }

        $accessCode->update([
            'revoked_at' => now(),
            'revoked_by' => $revoker->id,
        ]);
    }

    /**
     * Extract the code from a QR URL, or return the trimmed value as typed.
     */
    private function normalize(string $value): string
    {
        $value = trim($value);

        if (str_contains($value, '://')) {
            parse_str((string) parse_url($value, PHP_URL_QUERY), $query);
            $value = is_string($query['c'] ?? null) ? $query['c'] : '';
        }

        return Str::limit(trim($value), 64, '');
    }

    private function randomShortCode(): string
    {
        $alphabet = self::SHORT_CODE_ALPHABET;
        $code = '';

        for ($i = 0; $i < self::SHORT_CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    /**
     * @param  callable(): string  $generator
     */
    private function uniqueValue(string $column, callable $generator): string
    {
        do {
            $value = $generator();
        } while (AccessCode::where($column, $value)->exists());

        return $value;
    }
}
