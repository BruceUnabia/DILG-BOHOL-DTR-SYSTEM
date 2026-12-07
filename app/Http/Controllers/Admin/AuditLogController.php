<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\CorrectionRequest;
use App\Models\OutsideWorkRecord;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_if($request->user()->isOfficeAdmin(), 403);

        return Inertia::render('admin/AuditLogs', [
            'logs' => AuditLog::query()
                ->when(! $request->user()->isHumanResources(), fn ($query) => $query->whereIn('auditable_type', [
                    AttendanceRecord::class, CorrectionRequest::class, OutsideWorkRecord::class,
                ]))
                ->with('user:id,name')
                ->latest('id')
                ->paginate(50)
                ->through(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'user' => $log->user?->name,
                    'subject' => $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : null,
                    'old_values' => $log->old_values,
                    'new_values' => $log->new_values,
                    'ip_address' => $log->ip_address,
                    'created_at' => $log->created_at->toIso8601String(),
                ]),
        ]);
    }
}
