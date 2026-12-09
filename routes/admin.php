<?php

use App\Http\Controllers\Admin\AccessCodeController;
use App\Http\Controllers\Admin\AttendancePhotoController;
use App\Http\Controllers\Admin\AttendanceRecordController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CorrectionRequestController;
use App\Http\Controllers\Admin\DailyTimeRecordController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\FaceEnrollmentController;
use App\Http\Controllers\Admin\GoogleDriveController;
use App\Http\Controllers\Admin\OutsideWorkController;
use App\Http\Controllers\Admin\WorkplaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('can:monitor-attendance')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('attendance', [AttendanceRecordController::class, 'index'])->name('attendance.index');
        Route::get('attendance/{attendanceRecord}', [AttendanceRecordController::class, 'show'])->name('attendance.show');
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
    Route::resource('employees', EmployeeController::class)->except(['show', 'destroy'])->middleware('can:hr');
    Route::post('employees/{employee}/face-enrollment', [FaceEnrollmentController::class, 'store'])
        ->middleware(['can:hr', 'throttle:10,1'])->name('employees.face-enrollment.store');
    Route::delete('employees/{employee}/face-enrollment', [FaceEnrollmentController::class, 'destroy'])
        ->middleware('can:hr')->name('employees.face-enrollment.destroy');

    Route::middleware('can:office-operations')->group(function () {
        Route::get('daily-time-record', [DailyTimeRecordController::class, 'index'])->name('daily-time-record.index');
        Route::get('daily-time-record/download', [DailyTimeRecordController::class, 'download'])->name('daily-time-record.download');
    });

    Route::get('access-codes', [AccessCodeController::class, 'index'])->middleware('can:office-operations')->name('access-codes.index');
    Route::post('access-codes', [AccessCodeController::class, 'store'])->middleware('can:office-operations')->name('access-codes.store');
    Route::get('access-codes/{accessCode}', [AccessCodeController::class, 'show'])->middleware('can:office-operations')->name('access-codes.show');
    Route::post('access-codes/{accessCode}/revoke', [AccessCodeController::class, 'revoke'])->middleware('can:office-operations')->name('access-codes.revoke');

    Route::get('photos', [AttendancePhotoController::class, 'index'])->middleware('can:hr')->name('photos.index');
    Route::get('photos/{photo}/image', [AttendancePhotoController::class, 'image'])->middleware('can:hr')->name('photos.image');
    Route::post('photos/{photo}/retry', [AttendancePhotoController::class, 'retry'])->middleware('can:hr')->name('photos.retry');
    Route::post('photos/{photo}/review', [AttendancePhotoController::class, 'review'])->middleware('can:hr')->name('photos.review');

    Route::middleware('can:hr')->group(function () {
        Route::get('google-drive', [GoogleDriveController::class, 'show'])->name('google-drive.show');
        Route::get('google-drive/connect', [GoogleDriveController::class, 'connect'])->name('google-drive.connect');
        Route::get('google-drive/callback', [GoogleDriveController::class, 'callback'])->name('google-drive.callback');
        Route::post('google-drive/disconnect', [GoogleDriveController::class, 'disconnect'])->name('google-drive.disconnect');
        Route::post('google-drive/test', [GoogleDriveController::class, 'test'])->name('google-drive.test');
    });

    Route::get('outside-work', [OutsideWorkController::class, 'index'])->name('outside-work.index');
    Route::post('outside-work/{outsideWork}/review', [OutsideWorkController::class, 'review'])->middleware('can:office-operations')->name('outside-work.review');

    Route::get('corrections', [CorrectionRequestController::class, 'index'])->name('corrections.index');
    Route::post('corrections/{correction}/review', [CorrectionRequestController::class, 'review'])->middleware('can:office-operations')->name('corrections.review');

});
