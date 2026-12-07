<?php

namespace App\Services\Attendance;

use App\Models\AccessCode;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;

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
        public string $faceTurn,
    ) {}

    public static function issue(Session $session, Employee $employee, AccessCode $accessCode): self
    {
        $ticket = new self(
            $employee->id,
            $accessCode->id,
            $accessCode->workplace_id,
            now()->addMinutes(config()->integer('dtr.attendance_ticket_minutes')),
            random_int(0, 1) === 0 ? 'left' : 'right',
        );

        $session->put(self::SESSION_KEY, [
            'employee_id' => $ticket->employeeId,
            'access_code_id' => $ticket->accessCodeId,
            'workplace_id' => $ticket->workplaceId,
            'expires_at' => $ticket->expiresAt->getTimestamp(),
            'face_turn' => $ticket->faceTurn,
        ]);

        return $ticket;
    }

    /**
     * The unexpired ticket issued to this employee in this session, if any.
     */
    public static function current(Session $session, Employee $employee): ?self
    {
        $data = $session->get(self::SESSION_KEY);

        if (! is_array($data) || ($data['employee_id'] ?? null) !== $employee->id
            || ! in_array($data['face_turn'] ?? null, ['left', 'right'], true)) {
            return null;
        }

        $expiresAt = Carbon::createFromTimestamp((int) $data['expires_at'], config('app.timezone'));

        if ($expiresAt->isPast()) {
            $session->forget(self::SESSION_KEY);

            return null;
        }

        return new self($employee->id, (int) $data['access_code_id'], (int) $data['workplace_id'], $expiresAt, $data['face_turn']);
    }

    public static function consume(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }
}
