<?php

use App\Http\Controllers\Admin\AccessCodeController;
use App\Http\Controllers\Admin\AccessCodeMonitoringController;
use App\Http\Controllers\Admin\AccountProfileController;
use App\Http\Controllers\Admin\AttendanceRecordController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ClusterUserController;
use App\Http\Controllers\Admin\CorrectionRequestController;
use App\Http\Controllers\Admin\DailyTimeRecordController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EmployeeMonitoringController;
use App\Http\Controllers\Admin\GoogleDriveController;
use App\Http\Controllers\Admin\OutsideWorkController;
use App\Http\Controllers\Admin\WorkplaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:cluster-users')->prefix('users')->name('users.')->controller(ClusterUserController::class)->group(function () {
        Route::get('/', 'index')->name('index');
    });

    Route::middleware('can:hr')->prefix('employee-monitoring')->name('employee-monitoring.')->controller(EmployeeMonitoringController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{employee}', 'show')->name('show');
    });

    Route::middleware('can:hr')->prefix('google-drive')->name('google-drive.')->controller(GoogleDriveController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('connect', 'connect')->name('connect');
        Route::get('callback', 'callback')->name('callback');
        Route::post('test', 'test')->name('test');
        Route::post('activate', 'activate')->name('activate');
        Route::post('pause', 'pause')->name('pause');
        Route::post('transfer', 'transfer')->name('transfer');
    });

    Route::middleware('can:monitor-attendance')->group(function () {
        Route::get('access-code-monitoring', [AccessCodeMonitoringController::class, 'index'])->name('access-code-monitoring.index');
        Route::get('access-code-monitoring/{accessRequest}', [AccessCodeMonitoringController::class, 'show'])->name('access-code-monitoring.show');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('attendance', [AttendanceRecordController::class, 'index'])->name('attendance.index');
        Route::get('attendance/{attendanceRecord}', [AttendanceRecordController::class, 'show'])->name('attendance.show');
        Route::get('attendance/{attendanceRecord}/photo', [AttendanceRecordController::class, 'photo'])->name('attendance.photo');
        Route::get('map', [AttendanceRecordController::class, 'map'])->name('map');
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::get('workplaces', [WorkplaceController::class, 'index'])->middleware('can:office-operations')->name('workplaces.index');
    Route::get('workplaces/{workplace}/qr/preview', [WorkplaceController::class, 'previewQr'])
        ->middleware('can:office-operations')->name('workplaces.qr-preview');
    Route::get('workplaces/{workplace}/qr/{format}', [WorkplaceController::class, 'downloadQr'])
        ->whereIn('format', ['csv', 'png'])->middleware('can:office-operations')->name('workplaces.qr');
    Route::resource('workplaces', WorkplaceController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:hr');
    Route::get('workplaces/{workplace}', [WorkplaceController::class, 'show'])->middleware('can:office-operations')->name('workplaces.show');
    Route::post('employees/accounts/{user}/reactivate', [EmployeeController::class, 'reactivate'])->middleware('can:hr')->name('employees.reactivate');
    Route::get('employees', [EmployeeController::class, 'index'])->middleware('can:view-office-records')->name('employees.index');
    Route::resource('employees', EmployeeController::class)->only(['create', 'store', 'edit', 'update'])->middleware('can:hr');
    Route::get('employees/accounts/{user}', [AccountProfileController::class, 'staff'])->middleware('can:view-office-records')->name('employees.staff');
    Route::get('employees/{employee}', [AccountProfileController::class, 'employee'])->middleware('can:view-office-records')->name('employees.show');

    Route::get('daily-time-record', [DailyTimeRecordController::class, 'index'])->middleware('can:view-office-records')->name('daily-time-record.index');
    Route::get('daily-time-record/download', [DailyTimeRecordController::class, 'download'])->middleware('can:view-office-records')->name('daily-time-record.download');

    Route::middleware('can:review-access-codes')->prefix('access-codes')->name('access-codes.')->group(function () {
        Route::get('/', [AccessCodeController::class, 'index'])->name('index');
        Route::post('{accessRequest}/review', [AccessCodeController::class, 'review'])->name('review');
        Route::get('{accessCode}', [AccessCodeController::class, 'show'])->name('show');
        Route::post('{accessCode}/revoke', [AccessCodeController::class, 'revoke'])->name('revoke');
    });

    Route::get('outside-work/{outsideWork}/attachments/{attachment}', [OutsideWorkController::class, 'downloadAttachment'])
        ->scopeBindings()->middleware('can:review-attendance-requests')->name('outside-work.attachments.download');
    Route::get('outside-work', [OutsideWorkController::class, 'index'])->name('outside-work.index');
    Route::post('outside-work/{outsideWork}/review', [OutsideWorkController::class, 'review'])->middleware('can:review-attendance-requests')->name('outside-work.review');

    Route::get('corrections', [CorrectionRequestController::class, 'index'])->name('corrections.index');
    Route::post('corrections/{correction}/review', [CorrectionRequestController::class, 'review'])->middleware('can:review-attendance-requests')->name('corrections.review');

});
