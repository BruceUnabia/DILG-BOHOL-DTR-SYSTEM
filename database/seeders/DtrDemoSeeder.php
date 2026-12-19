<?php

namespace Database\Seeders;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceType;
use App\Enums\GeofenceStatus;
use App\Enums\LocationSource;
use App\Enums\OfficialBusinessPeriod;
use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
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
        DB::transaction(function () use ($codes, $geofence, $today) {
            $provincial = $this->workplace('Demo Provincial Office', 'Simulated site in Tagbilaran City', 9.6516, 123.8675);
            $field = $this->workplace('Demo Field Office', 'Simulated site in Tubigon', 9.9535, 123.9610);
            $hr = $this->account('HRDemo', UserRole::HumanResources);
            $this->account('PDDemo', UserRole::ProvincialDirector);
            $fieldOfficerAccount = $this->account('FODemo', UserRole::FieldOfficer);
            $clusterHead = $this->account('CHDemo', UserRole::ClusterHead, $field);
            $opdAccount = $this->account('OPDDemo', UserRole::Opd);
            $this->retirePreviousLogins();

            $fieldOfficer = $this->employee('DEMO-004', 'Eva Cruz (Demo)', 'Field Officer', $field, $fieldOfficerAccount);
            $opdEmployee = $this->employee('DEMO-005', 'Ramon Santos (Demo)', 'OPD', $provincial, $opdAccount);

            foreach ([$provincial, $field] as $workplace) {
                $codes->permanent($workplace, $hr);
            }

            AccessCodeRequest::firstOrCreate([
                'employee_id' => $fieldOfficer->id,
                'user_id' => $fieldOfficerAccount->id,
                'workplace_id' => $field->id,
            ], ['reason' => 'The posted QR code is damaged.']);

            $recent = $today->subWeekdays(1);
            $fourPunchDay = $today->subWeekdays(2);
            $this->day($fieldOfficer, $field, $recent, ['08:10', '17:05'], GeofenceStatus::Outside, $geofence);
            $this->day($opdEmployee, $provincial, $recent, ['08:02', '17:01'], GeofenceStatus::Within, $geofence);

            $this->business($fieldOfficer, $today, 'Barangay field visit', 'Demo barangay hall', OfficialBusinessPeriod::Morning, RequestStatus::Pending, $clusterHead, $hr);
            $this->business($fieldOfficer, $today, 'Municipal project inspection', 'Demo municipal site', OfficialBusinessPeriod::Afternoon, RequestStatus::Endorsed, $clusterHead, $hr);
            $this->business($opdEmployee, $today, 'Provincial office coordination', 'Demo provincial conference room', OfficialBusinessPeriod::Morning, RequestStatus::Pending, null, $hr);
            $this->business($opdEmployee, $fourPunchDay, 'Interoffice records handover', 'Demo records center', OfficialBusinessPeriod::WholeDay, RequestStatus::Approved, null, $hr);
        });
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
            ->whereIn('email', [
                'admin@dilg-demo.test',
                'employee@dilg-demo.test',
                'field-admin@dilg-demo.test',
                'employee-2@dilg-demo.test',
                'field-employee@dilg-demo.test',
            ])
            ->where('is_active', true)
            ->get();

        foreach ($previousUsers->concat($originalUsers) as $user) {
            $user->forceFill(['is_active' => false, 'password' => Str::random(64), 'remember_token' => null])->save();
        }
    }

    private function employee(string $code, string $name, string $position, Workplace $workplace, User $user): Employee
    {
        $employee = Employee::query()->firstOrNew(['employee_code' => $code], [
            'full_name' => $name,
            'position' => $position,
        ]);
        $employee->fill([
            'user_id' => $user->id,
            'default_workplace_id' => $workplace->id,
            'is_active' => true,
        ])->save();

        return $employee;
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

    private function business(Employee $employee, CarbonInterface $date, string $activity, string $location, OfficialBusinessPeriod $period, RequestStatus $status, ?User $endorser, User $hr): void
    {
        $approved = $status === RequestStatus::Approved;
        $endorsedBy = $approved || $status === RequestStatus::Endorsed ? $endorser : null;
        $record = $employee->outsideWorkRecords()->firstOrCreate(['activity_name' => $activity], [
            'work_date' => $date,
            'reason' => 'Fictional activity for the DTR demo.',
            'location' => $location,
            'period' => $period,
            'status' => $status,
            'endorsed_by' => $endorsedBy?->id,
            'endorsed_at' => $endorsedBy === null ? null : now()->subMinutes(10),
            'endorsement_notes' => $endorsedBy === null ? null : 'Demo endorsement complete.',
            'reviewed_by' => $approved ? $hr->id : null,
            'reviewed_at' => $approved ? now() : null,
            'review_notes' => $approved ? 'Demo HR confirmation complete.' : null,
        ]);

        if ($endorsedBy !== null) {
            $this->recordBusinessReview($record, $endorsedBy, RequestStatus::Pending, RequestStatus::Endorsed);
        }

        if ($approved) {
            $previousStatus = $endorsedBy === null ? RequestStatus::Pending : RequestStatus::Endorsed;
            $this->recordBusinessReview($record, $hr, $previousStatus, RequestStatus::Approved);
        }
    }

    private function recordBusinessReview(OutsideWorkRecord $record, User $actor, RequestStatus $previousStatus, RequestStatus $status): void
    {
        $action = 'outside_work.'.$status->value;
        if ($record->wasRecentlyCreated) {
            AuditLog::record($action, $record, ['status' => $previousStatus->value], ['status' => $status->value], actor: $actor);

            return;
        }

        AuditLog::query()->whereMorphedTo('auditable', $record)
            ->where('user_id', $actor->id)
            ->where('action', $action)
            ->whereNull('actor_role')
            ->update(['actor_role' => $actor->role->value, 'workplace_id' => $record->employee->default_workplace_id]);
    }
}
