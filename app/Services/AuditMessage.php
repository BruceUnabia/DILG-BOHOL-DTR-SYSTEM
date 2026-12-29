<?php

namespace App\Services;

use App\Enums\CorrectionType;
use App\Enums\UserRole;
use App\Models\AccessCodeRequest;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Models\OutsideWorkRecord;
use App\Models\User;
use App\Models\Workplace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class AuditMessage
{
    public static function label(string $action): string
    {
        return match ($action) {
            'access_code.requested' => 'Requested a one-time access code',
            'access_code.approved' => 'Approved access code request',
            'access_code.rejected' => 'Rejected access code request',
            'access_code.created' => 'Created access code',
            'access_code.revoked' => 'Revoked access code',
            'correction.approved' => 'Approved correction request',
            'correction.endorsed' => 'Endorsed correction request',
            'correction.rejected' => 'Rejected correction request',
            'correction.returned' => 'Returned correction request',
            'attendance.created_by_correction' => 'Added an attendance entry through a correction',
            'attendance.adjusted' => 'Adjusted attendance time',
            'attendance.voided' => 'Voided attendance entry',
            'outside_work.approved' => 'Approved Official Business request',
            'outside_work.endorsed' => 'Endorsed Official Business request',
            'outside_work.rejected' => 'Rejected Official Business request',
            'outside_work.returned' => 'Returned Official Business request',
            'outside_work.attachment_downloaded' => 'Downloaded an Official Business attachment',
            'outside_work.attachments_updated' => 'Updated Official Business attachments',
            'dtr.exported' => 'Exported a daily time record',
            'employee.created' => 'Created employee profile',
            'employee.updated' => 'Updated employee profile',
            'user.created' => 'Created staff account',
            'user.reactivated' => 'Reactivated account',
            'workplace.created' => 'Created workplace',
            'workplace.updated' => 'Updated workplace',
            'drive.connected' => 'Connected Google Drive',
            'google_drive.connected' => 'Connected Google Drive (legacy)',
            'drive.activated' => 'Activated Google Drive',
            'drive.tested' => 'Tested the Google Drive connection',
            'drive.paused' => 'Paused Google Drive transfers',
            'drive.check_failed' => 'Google Drive connection check failed',
            'drive.recovery_tested' => 'Tested photo recovery from Google Drive',
            'drive.transfer_started' => 'Started a Google Drive transfer',
            'photo.viewed' => 'Viewed the attendance photo',
            'photo.reviewed' => 'Reviewed the attendance photo',
            'photo.uploaded' => 'Uploaded a photo to Google Drive',
            'photo.local_removed' => 'Removed the local copy of a photo',
            'photo.remote_check_failed' => 'Google Drive photo verification failed',
            'photo.cleanup_failed' => 'Local photo cleanup failed',
            'photo.transfer_failed' => 'Photo transfer failed',
            default => Str::ucfirst(str_replace(['.', '_'], ' ', $action)),
        };
    }

    public static function describe(AuditLog $log): string
    {
        $subject = $log->relationLoaded('auditable') ? $log->auditable : null;
        $id = $log->auditable_id;
        $ref = $id ? " #{$id}" : '';
        $after = $log->new_values ?? [];
        $before = $log->old_values ?? [];
        $label = self::label($log->action);
        $name = match (true) {
            $subject instanceof CorrectionRequest, $subject instanceof AccessCodeRequest,
            $subject instanceof AttendanceRecord, $subject instanceof OutsideWorkRecord => $subject->employee?->full_name,
            $subject instanceof Employee => $subject->full_name,
            $subject instanceof User, $subject instanceof Workplace => $subject->name,
            default => null,
        };
        $for = $name ? " for {$name}" : '';
        $correction = isset($after['correction_request_id']) ? " under correction request #{$after['correction_request_id']}" : '';
        $transaction = $subject instanceof AttendanceRecord && $subject->transaction_number
            ? ' '.$subject->transaction_number : $ref;

        switch ($log->action) {
            case 'correction.approved':
            case 'correction.endorsed':
            case 'correction.rejected':
            case 'correction.returned':
                $type = CorrectionType::tryFrom($after['type'] ?? '') ?? ($subject instanceof CorrectionRequest ? $subject->type : null);

                return $label.$ref.($type ? ' ('.strtolower($type->label()).')' : '').$for;
            case 'attendance.created_by_correction':
                $entry = match ($after['type'] ?? null) {
                    'time_in' => 'a time-in',
                    'time_out' => 'a time-out',
                    default => 'an attendance entry',
                };

                return "Added {$entry}".$for.self::date($after['effective_at'] ?? null, ' on ').$correction;
            case 'attendance.adjusted':
                return $label.$for.self::date($before['effective_at'] ?? null, ' from ').self::date($after['effective_at'] ?? null, ' to ').$correction;
            case 'attendance.voided':
                return $label.$transaction.$for.$correction;
            case 'photo.viewed':
                return $label.' for attendance entry'.$transaction.($name ? " ({$name})" : '');
            case 'access_code.requested':
                return $label.$for.($id ? " (request #{$id})" : '');
            case 'access_code.approved':
                return $label.$ref.$for.self::date($after['expires_at'] ?? null, ', valid until ');
            case 'dtr.exported':
                $format = $after['format'] ?? '';
                $message = $format === 'print' ? 'Prepared a DTR print view' : 'Exported the DTR'.($format ? ' as '.strtoupper($format) : '');
                $scope = $for ?: ($id ? " for employee #{$id}" : '');
                if (isset($after['workplace_id'])) {
                    $scope .= " at workplace #{$after['workplace_id']}";
                }

                return $message.$scope.self::date($after['date_from'] ?? null, ' from ').self::date($after['date_to'] ?? null, ' through ');
            case 'workplace.created':
            case 'workplace.updated':
                $office = $before['name'] ?? $after['name'] ?? $name;
                $changes = [];
                foreach (['geofence_radius_meters' => 'geofence radius', 'max_gps_accuracy_meters' => 'GPS accuracy limit'] as $key => $field) {
                    if (isset($before[$key], $after[$key]) && $before[$key] != $after[$key]) {
                        $changes[] = "{$field} from {$before[$key]} m to {$after[$key]} m";
                    }
                }
                $target = $office ? " {$office}" : $ref;

                return $changes ? 'Changed '.implode(' and ', $changes).' at'.($office ? $target : ' workplace'.$ref) : $label.$target;
            case 'user.created':
                $role = ($after['role'] ?? null) === 'opd' ? UserRole::ProgramCoordinator : UserRole::tryFrom($after['role'] ?? '');

                return $label.($for ?: $ref).($role ? ' ('.$role->label().')' : '');
            case 'employee.created':
            case 'employee.updated':
                $employee = $after['full_name'] ?? $name;

                return $label.($employee ? " for {$employee}" : $ref);
            case 'outside_work.attachment_downloaded':
                return $label.(isset($after['request_id']) ? " for request #{$after['request_id']}" : $ref);
            case 'outside_work.attachments_updated':
                return $label.' for request'.$ref.($name ? " ({$name})" : '');
            case 'drive.transfer_started':
                $count = $after['photos'] ?? null;

                return $label.($count !== null ? " for {$count} ".Str::plural('photo', $count) : '');
            default:
                return $label.$ref.$for;
        }
    }

    private static function date(?string $value, string $prefix): string
    {
        if (! $value || strtotime($value) === false) {
            return '';
        }
        $date = CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));

        return $prefix.$date->format(strlen($value) === 10 ? 'M j, Y' : 'M j, Y g:i A');
    }
}
