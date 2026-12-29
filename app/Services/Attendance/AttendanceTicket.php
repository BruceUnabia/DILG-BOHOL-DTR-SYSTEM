<?php

namespace App\Services\Attendance;

use App\Models\AccessCode;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A short-lived, single-use permission stored in the employee's server-side session after a
 * successful QR / access-code scan. Attendance cannot be submitted without one, so posting
 * directly to the attendance endpoint without scanning is rejected.
 */
final readonly class AttendanceTicket
{
    private const SESSION_KEY = 'dtr.attendance_ticket';

    public function __construct(
        public int $employeeId,
        public int $accessCodeId,
        public int $workplaceId,
        public CarbonInterface $expiresAt,
        public int $lastRecordId,
        public string $reference,
    ) {}

    public static function issue(Session $session, Employee $employee, AccessCode $accessCode): self
    {
        $ticket = new self(
            $employee->id,
            $accessCode->id,
            $accessCode->workplace_id,
            now()->addMinutes(config()->integer('dtr.attendance_ticket_minutes')),
            (int) $employee->attendanceRecords()->max('id'),
            (string) Str::uuid(),
        );

        $session->put(self::SESSION_KEY, [
            'employee_id' => $ticket->employeeId,
            'access_code_id' => $ticket->accessCodeId,
            'workplace_id' => $ticket->workplaceId,
            'reference' => $ticket->reference,
            'last_record_id' => $ticket->lastRecordId,
            'expires_at' => $ticket->expiresAt->getTimestamp(),
        ]);

        return $ticket;
    }

    /**
     * The unexpired ticket issued to this employee in this session, if any.
     */
    public static function current(Session $session, Employee $employee): ?self
    {
        $data = $session->get(self::SESSION_KEY);

        if (! is_array($data) || ($data['employee_id'] ?? null) !== $employee->id) {
            return null;
        }

        $expiresAt = Carbon::createFromTimestamp((int) $data['expires_at'], config('app.timezone'));

        if (! isset($data['last_record_id'], $data['reference']) || $expiresAt->lessThanOrEqualTo(now())) {
            $session->forget(self::SESSION_KEY);

            return null;
        }

        return new self($employee->id, (int) $data['access_code_id'], (int) $data['workplace_id'], $expiresAt, (int) $data['last_record_id'], $data['reference']);
    }

    public static function consume(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }
}
