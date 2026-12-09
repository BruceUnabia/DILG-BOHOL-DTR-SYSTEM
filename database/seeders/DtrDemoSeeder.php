<?php

namespace Database\Seeders;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\CorrectionType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Models\Workplace;
use App\Services\Attendance\AccessCodeService;
use App\Services\Geofence\GeofenceCalculator;
use App\Services\Geofence\LocationReading;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DtrDemoSeeder extends Seeder
{
    public function run(AccessCodeService $codes, GeofenceCalculator $geofence): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The DTR demo seeder is available in local and testing environments.');
        }

        $today = today();
        $start = $today->subWeekdays(5);

        DB::transaction(function () use ($codes, $geofence, $today, $start) {
            $provincial = $this->workplace('Demo Provincial Office', 'Simulated site in Tagbilaran City', 9.6516, 123.8675);
            $field = $this->workplace('Demo Field Office', 'Simulated site in Tubigon', 9.9535, 123.9610);
            $hr = $this->account('HRDemo', UserRole::HumanResources);
            $this->account('PDDemo', UserRole::ProvincialDirector);
            $admin = $this->account('AdminDemo', UserRole::Admin, $provincial);
            $employee = $this->account('UserDemo', UserRole::Employee);
            $this->retirePreviousLogins();

            $ana = $this->employee('DEMO-001', 'Ana Reyes (Demo)', 'Administrative Assistant', $provincial, $employee);
            $marco = $this->employee('DEMO-002', 'Marco Lim (Demo)', 'Records Officer', $provincial);
            $lia = $this->employee('DEMO-003', 'Lia Torres (Demo)', 'Field Officer', $field);

            foreach ([$provincial, $field] as $workplace) {
                $codes->permanent($workplace, $hr);
                if (! $workplace->accessCodes()->where('label', 'Demo temporary code')->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
                    $codes->generate($workplace, $hr, 'Demo temporary code');
                }
            }

            $recent = $today->subWeekdays(1);
            $fourPunchDay = $today->subWeekdays(2);
            $afternoonBusiness = $today->subWeekdays(3);
            $morningBusiness = $today->subWeekdays(4);

            $this->day($ana, $provincial, $fourPunchDay, ['08:05', '12:03', '13:04', '17:09'], GeofenceStatus::Within, $geofence);
            $this->day($ana, $provincial, $morningBusiness, ['13:02', '17:06'], GeofenceStatus::Within, $geofence);
            $this->day($ana, $provincial, $afternoonBusiness, ['08:00', '11:58'], GeofenceStatus::Within, $geofence);
            $this->day($ana, $provincial, $recent, ['08:11', '17:12'], GeofenceStatus::Outside, $geofence);
            $this->day($marco, $provincial, $recent, ['08:02', '17:02'], GeofenceStatus::Within, $geofence);
            $this->day($lia, $field, $recent, ['08:04', '17:15'], GeofenceStatus::Within, $geofence);
            $this->day($lia, $field, $fourPunchDay, ['08:09', '17:05'], GeofenceStatus::Outside, $geofence);

            if (! $marco->attendanceRecords()->whereDate('recorded_at', $today->toDateString())->exists() && $marco->openTimeIn() === null) {
                $this->punch($marco, $provincial, now()->startOfMinute(), GeofenceStatus::Unverified, $geofence);
            }

            $this->business($ana, $start, 'Municipal site inspection', 'Demo municipal hall', OfficialBusinessPeriod::WholeDay, RequestStatus::Approved, $admin, $hr);
            $this->business($ana, $morningBusiness, 'Barangay records review', 'Demo barangay hall', OfficialBusinessPeriod::Morning, RequestStatus::Approved, $admin, $hr);
            $this->business($ana, $afternoonBusiness, 'Provincial coordination meeting', 'Demo conference room', OfficialBusinessPeriod::Afternoon, RequestStatus::Approved, $admin, $hr);
            $this->business($ana, $today->addDay(), 'Office coordination visit', 'Demo Bohol partner office', OfficialBusinessPeriod::Morning, RequestStatus::Pending, $admin, $hr);
            $this->business($marco, $today, 'Records handover', 'Demo records center', OfficialBusinessPeriod::Afternoon, RequestStatus::Endorsed, $admin, $hr);
            $this->business($lia, $today, 'Field training workshop', 'Demo Tubigon training venue', OfficialBusinessPeriod::WholeDay, RequestStatus::Pending, $admin, $hr);

            $ana->correctionRequests()->firstOrCreate(
                ['reason' => 'Demo correction: QR scanner was unavailable.'],
                ['type' => CorrectionType::MissingTimeIn, 'proposed_time' => $recent->setTime(13, 0), 'status' => RequestStatus::Pending],
            );
            $marco->correctionRequests()->firstOrCreate(
                ['reason' => 'Demo correction: morning punch was missed.'],
                [
                    'type' => CorrectionType::MissingTimeIn,
                    'proposed_time' => $fourPunchDay->setTime(8, 0),
                    'proposed_end_time' => $fourPunchDay->setTime(17, 0),
                    'status' => RequestStatus::Endorsed,
                    'endorsed_by' => $admin->id,
                    'endorsed_at' => now(),
                    'endorsement_notes' => 'Demo office review complete.',
                ],
            );
        });

        $this->command?->info('Demo DTR range for DEMO-001: '.$start->toDateString().' to '.$today->toDateString());
    }

    private function workplace(string $name, string $address, float $latitude, float $longitude): Workplace
    {
        return Workplace::query()->firstOrCreate(['name' => $name], [
            'address' => $address,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'geofence_radius_meters' => 100,
            'max_gps_accuracy_meters' => 75,
        ]);
    }

    private function account(string $login, UserRole $role, ?Workplace $workplace = null): User
    {
        $email = config()->string('dtr.demo_logins.'.strtolower($login));
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $login,
            'role' => $role,
            'workplace_id' => $workplace?->id,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'is_active' => true,
        ]);

        if (! $user->exists || ! Hash::check('password', $user->password)) {
            $user->forceFill(['password' => 'password', 'remember_token' => null]);
        }

        $user->save();

        return $user;
    }

    private function retirePreviousLogins(): void
    {
        $originalAccounts = [
            'admin@example.com' => 'DTR Administrator',
            'employee1@example.com' => 'Juan Dela Cruz',
            'employee2@example.com' => 'Maria Santos',
            'employee3@example.com' => 'Jose Reyes',
        ];

        $originalUsers = User::query()->whereIn('email', array_keys($originalAccounts))->where('is_active', true)->get()
            ->filter(fn (User $user) => $user->name === $originalAccounts[$user->email] && Hash::check('password', $user->password));

        $previousUsers = User::query()
            ->whereIn('email', ['field-admin@dilg-demo.test', 'employee-2@dilg-demo.test', 'field-employee@dilg-demo.test'])
            ->where('is_active', true)
            ->get();

        foreach ($previousUsers->concat($originalUsers) as $user) {
            $user->forceFill(['is_active' => false, 'password' => Str::random(64), 'remember_token' => null])->save();
        }
    }

    private function employee(string $code, string $name, string $position, Workplace $workplace, ?User $user = null): Employee
    {
        return Employee::query()->firstOrCreate(['employee_code' => $code], [
            'user_id' => $user?->id,
            'full_name' => $name,
            'position' => $position,
            'default_workplace_id' => $workplace->id,
        ]);
    }

    /** @param list<string> $times */
    private function day(Employee $employee, Workplace $workplace, CarbonInterface $date, array $times, GeofenceStatus $status, GeofenceCalculator $geofence): void
    {
        $arrival = null;
        foreach ($times as $time) {
            $punch = $this->punch($employee, $workplace, $date->copy()->setTimeFromTimeString($time), $status, $geofence, $arrival);
            $arrival = $arrival === null ? $punch : null;
        }
    }

    private function punch(Employee $employee, Workplace $workplace, CarbonInterface $time, GeofenceStatus $status, GeofenceCalculator $geofence, ?AttendanceRecord $arrival = null): AttendanceRecord
    {
        $reading = $status === GeofenceStatus::Unverified
            ? LocationReading::unavailable('Simulated demo with no GPS reading.')
            : new LocationReading(
                $workplace->latitude + ($status === GeofenceStatus::Outside ? 0.004 : 0.0001),
                $workplace->longitude,
                12,
                LocationSource::Simulated,
            );
        $result = $geofence->evaluate($workplace, $reading);
        $record = $employee->attendanceRecords()->firstOrCreate([
            'workplace_id' => $workplace->id,
            'type' => $arrival === null ? AttendanceType::TimeIn : AttendanceType::TimeOut,
            'recorded_at' => $time,
        ], [
            'source' => AttendanceSource::Scan,
            'paired_time_in_id' => $arrival?->id,
            'effective_at' => $time,
            'latitude' => $reading->latitude,
            'longitude' => $reading->longitude,
            'gps_accuracy_meters' => $reading->accuracyMeters,
            'distance_meters' => $result->distanceMeters,
            'geofence_radius_meters' => $result->radiusMeters,
            'geofence_status' => $result->status,
            'location_source' => $reading->source,
            'location_error' => $reading->error,
        ]);

        if ($record->wasRecentlyCreated) {
            $record->forceFill(['transaction_number' => AttendanceRecord::formatTransactionNumber($record->id)])->save();
        }

        return $record;
    }

    private function business(Employee $employee, CarbonInterface $date, string $activity, string $location, OfficialBusinessPeriod $period, RequestStatus $status, User $admin, User $hr): void
    {
        $approved = $status === RequestStatus::Approved;
        $endorsed = $approved || $status === RequestStatus::Endorsed;
        $record = $employee->outsideWorkRecords()->firstOrCreate(['activity_name' => $activity], [
            'work_date' => $date,
            'reason' => 'Fictional activity for the DTR demo.',
            'location' => $location,
            'period' => $period,
            'status' => $status,
            'endorsed_by' => $endorsed ? $admin->id : null,
            'endorsed_at' => $endorsed ? now()->subMinutes(10) : null,
            'endorsement_notes' => $endorsed ? 'Demo office review complete.' : null,
            'reviewed_by' => $approved ? $hr->id : null,
            'reviewed_at' => $approved ? now() : null,
            'review_notes' => $approved ? 'Demo HR confirmation complete.' : null,
        ]);

        if ($record->wasRecentlyCreated && $endorsed) {
            AuditLog::record('outside_work.endorsed', $record, ['status' => 'pending'], ['status' => 'endorsed'])
                ->forceFill(['user_id' => $admin->id])->save();
        }

        if ($record->wasRecentlyCreated && $approved) {
            AuditLog::record('outside_work.approved', $record, ['status' => 'endorsed'], ['status' => 'approved'])
                ->forceFill(['user_id' => $hr->id])->save();
        }
    }
}
