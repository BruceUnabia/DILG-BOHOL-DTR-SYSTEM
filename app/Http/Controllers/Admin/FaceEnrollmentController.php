<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\Attendance\FaceVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class FaceEnrollmentController extends Controller
{
    public function store(Request $request, Employee $employee, FaceVerification $faces): RedirectResponse
    {
        $request->validate([
            'face_capture' => ['required', 'image', 'mimes:jpeg,png', 'max:5120', 'dimensions:min_width=240,min_height=240,max_width=4096,max_height=4096'],
        ]);
        $template = $faces->enroll($request->file('face_capture'));

        DB::transaction(function () use ($employee, $template) {
            $employee->forceFill(['face_template' => $template])->save();
            AuditLog::record('employee.face_enrolled', $employee);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Face enrollment saved.')]);

        return back();
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        DB::transaction(function () use ($employee) {
            $employee->forceFill(['face_template' => null])->save();
            AuditLog::record('employee.face_enrollment_removed', $employee);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Face enrollment removed.')]);

        return back();
    }
}
