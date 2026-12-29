<?php

namespace Database\Seeders;

use App\Enums\AccessCodeUseResult;
use App\Enums\AttendanceType;
use App\Enums\LocationSource;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use App\Services\Attendance\AccessCodeService;
use App\Services\Geofence\GeofenceCalculator;
use App\Services\Geofence\LocationReading;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class AccessCodeMonitoringDemoSeeder extends Seeder
{
    public function run(AccessCodeService $codes, GeofenceCalculator $calculator): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Monitoring examples are restricted to local and testing environments.');
        }

        DB::transaction(function () use ($codes, $calculator): void {
            $field = Workplace::where('name', 'Demo Field Office')->sole();
            $office = Workplace::where('name', 'Demo Provincial Office')->sole();
            $hr = User::where('email', config('dtr.demo_logins.hrdemo'))->where('role', UserRole::HumanResources)->sole();
            $head = User::where('email', config('dtr.demo_logins.chdemo'))->where('role', UserRole::ClusterHead)->where('workplace_id', $field->id)->sole();
            $now = CarbonImmutable::now();
            $names = ['Lina Reyes', 'Carlo Flores', 'Maya Lim', 'Nico Ramos', 'Ana Garcia', 'Paolo Cruz'];
            foreach ($names as $i => $name) {
                $site = $i < 3 ? $field : $office;
                $reviewer = $i < 3 ? $head : $hr;
                $employee = $this->employee($name, $i + 1, $site, $i < 3 ? UserRole::FieldOfficer : UserRole::ProgramCoordinator);
                $workday = $now->subWeekdays(2 + $i)->startOfDay();
                $this->ticket($codes, $employee, $reviewer, $now->startOfMonth()->subDays(3 + $i)->setTime(8, 0), 'previous', 'Previous month office visit.', 'expired');
                $arrival = null;
                foreach ([8, 17] as $hour) {
                    $time = $workday->setTime($hour, $i);
                    $ticket = $this->ticket($codes, $employee, $reviewer, $time->subMinutes(5), 'punch-'.$hour,
                        $hour === 8 ? 'The entrance QR poster is being replaced.' : 'The scanner could not focus at departure.', 'used');
                    if (! $ticket->wasRecentlyCreated) {
                        continue;
                    }
                    $reading = $i === 2 ? LocationReading::unavailable('Demo device could not obtain GPS.')
                        : new LocationReading($site->latitude + ($i % 2 === 0 ? 0.003 : 0.0001), $site->longitude, 12, LocationSource::Simulated);
                    $result = $calculator->evaluate($site, $reading);
                    $record = $employee->attendanceRecords()->create([
                        'workplace_id' => $site->id, 'access_code_id' => $ticket->accessCode?->id,
                        'type' => $hour === 8 ? AttendanceType::TimeIn : AttendanceType::TimeOut,
                        'paired_time_in_id' => $arrival?->id, 'recorded_at' => $time, 'effective_at' => $time,
                        'latitude' => $reading->latitude, 'longitude' => $reading->longitude, 'gps_accuracy_meters' => $reading->accuracyMeters,
                        'distance_meters' => $result->distanceMeters, 'geofence_radius_meters' => $result->radiusMeters,
                        'geofence_status' => $result->status, 'location_source' => $reading->source, 'location_error' => $reading->error,
                    ]);
                    $record->forceFill(['transaction_number' => AttendanceRecord::formatTransactionNumber($record->id)])->save();
                    $arrival = $record;
                }
                $this->ticket($codes, $employee, $hr, $workday->addDay()->setTime(9, 10), 'interrupted', 'Connection lost before attendance was submitted.', 'used');
                $this->ticket($codes, $employee, $reviewer, $now->subDays(2)->setTime(7, 30 + $i), 'review', 'I cannot access the posted QR code.', ['expired', 'rejected', 'revoked'][$i % 3]);
                $this->ticket($codes, $employee, $reviewer, $now->subMinutes(15 + $i * 4), 'recent', 'Temporary access requested while the scanner is unavailable.', ['pending', 'active', 'rejected', 'active', 'pending', 'revoked'][$i]);
            }
        });
    }

    private function employee(string $name, int $number, Workplace $site, UserRole $role): Employee
    {
        $code = sprintf('DEMO-AC-%02d', $number);
        $email = strtolower($code).'@dilg-demo.test';
        $existing = Employee::where('employee_code', $code)->lockForUpdate()->first();
        if ($existing) {
            if ($existing->user?->email !== $email || $existing->default_workplace_id !== $site->id) {
                throw new RuntimeException("Demo identity changed for $code. No records added.");
            }

            return $existing;
        }

        $name .= ' (Demo)';
        $user = User::create(['name' => $name, 'email' => $email, 'password' => Str::random(64), 'role' => $role, 'is_active' => true]);

        return Employee::create(['employee_code' => $code, 'full_name' => $name, 'position' => $role === UserRole::ProgramCoordinator ? 'Program Coordinator' : $role->label(),
            'user_id' => $user->id, 'default_workplace_id' => $site->id, 'is_active' => true]);
    }

    private function ticket(AccessCodeService $codes, Employee $employee, User $reviewer, CarbonImmutable $time, string $sample, string $reason, string $state): AccessCodeRequest
    {
        $ticket = AccessCodeRequest::firstOrCreate([
            'employee_id' => $employee->id, 'user_id' => $employee->user_id, 'workplace_id' => $employee->default_workplace_id,
            'reason' => "[Demo $sample] $reason",
        ], ['created_at' => $time, 'updated_at' => $time]);
        if (! $ticket->wasRecentlyCreated || $state === 'pending') {
            return $ticket;
        }
        $reviewed = $time->addMinutes(2);
        $approved = $state !== 'rejected';
        $code = $approved ? $codes->generate($ticket, $reviewer) : null;
        $ticket->forceFill([
            'status' => $approved ? RequestStatus::Approved : RequestStatus::Rejected,
            'reviewed_by' => $reviewer->id, 'reviewed_at' => $reviewed, 'updated_at' => $reviewed,
            'access_code_id' => $code?->id, 'review_notes' => $approved ? 'Demo request verified.' : 'Demo request declined. Please use the replacement QR poster.',
        ])->save();

        if ($code) {
            $used = $state === 'used' ? $reviewed->addMinute() : null;
            $revoked = $state === 'revoked' ? $reviewed->addMinutes(3) : null;
            $code->forceFill([
                'created_at' => $reviewed, 'updated_at' => $used ?? $revoked ?? $reviewed,
                'expires_at' => $state === 'expired' ? $reviewed->addHour() : $reviewed->addHours(config()->integer('dtr.access_code_ttl_hours')),
                'use_count' => $used ? 1 : 0, 'last_used_at' => $used, 'revoked_at' => $revoked, 'revoked_by' => $revoked ? $reviewer->id : null,
            ])->save();
            if ($used) {
                $code->uses()->create(['employee_id' => $employee->id, 'user_id' => $employee->user_id,
                    'result' => AccessCodeUseResult::Accepted, 'submitted_value' => '[manual]', 'created_at' => $used, 'user_agent' => 'Monitoring demo']);
            }
        }

        return $ticket;
    }
}
