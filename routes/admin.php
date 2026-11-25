<?php

use App\Http\Controllers\Admin\AccessCodeController;
use App\Http\Controllers\Admin\AttendancePhotoController;
use App\Http\Controllers\Admin\AttendanceRecordController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CorrectionRequestController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\GoogleDriveController;
use App\Http\Controllers\Admin\OutsideWorkController;
use App\Http\Controllers\Admin\WorkplaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('attendance', [AttendanceRecordController::class, 'index'])->name('attendance.index');
    Route::get('attendance/{attendanceRecord}', [AttendanceRecordController::class, 'show'])->name('attendance.show');
    Route::get('map', [AttendanceRecordController::class, 'map'])->name('map');

    Route::resource('workplaces', WorkplaceController::class)->except(['show', 'destroy']);
    Route::resource('employees', EmployeeController::class)->except(['show', 'destroy']);

    Route::get('access-codes', [AccessCodeController::class, 'index'])->name('access-codes.index');
    Route::post('access-codes', [AccessCodeController::class, 'store'])->name('access-codes.store');
    Route::get('access-codes/{accessCode}', [AccessCodeController::class, 'show'])->name('access-codes.show');
    Route::post('access-codes/{accessCode}/revoke', [AccessCodeController::class, 'revoke'])->name('access-codes.revoke');

    Route::get('photos', [AttendancePhotoController::class, 'index'])->name('photos.index');
    Route::get('photos/{photo}/image', [AttendancePhotoController::class, 'image'])->name('photos.image');
    Route::post('photos/{photo}/retry', [AttendancePhotoController::class, 'retry'])->name('photos.retry');
    Route::post('photos/{photo}/review', [AttendancePhotoController::class, 'review'])->name('photos.review');

    Route::get('google-drive', [GoogleDriveController::class, 'show'])->name('google-drive.show');
    Route::get('google-drive/connect', [GoogleDriveController::class, 'connect'])->name('google-drive.connect');
    Route::get('google-drive/callback', [GoogleDriveController::class, 'callback'])->name('google-drive.callback');
    Route::post('google-drive/disconnect', [GoogleDriveController::class, 'disconnect'])->name('google-drive.disconnect');
    Route::post('google-drive/test', [GoogleDriveController::class, 'test'])->name('google-drive.test');

    Route::get('outside-work', [OutsideWorkController::class, 'index'])->name('outside-work.index');
    Route::post('outside-work/{outsideWork}/review', [OutsideWorkController::class, 'review'])->name('outside-work.review');

    Route::get('corrections', [CorrectionRequestController::class, 'index'])->name('corrections.index');
    Route::post('corrections/{correction}/review', [CorrectionRequestController::class, 'review'])->name('corrections.review');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
