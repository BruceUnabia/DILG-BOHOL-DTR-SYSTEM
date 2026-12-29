<?php

use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Employee\AccessCodeRequestController;
use App\Http\Controllers\Employee\AttendanceController;
use App\Http\Controllers\Employee\CorrectionRequestController;
use App\Http\Controllers\Employee\OutsideWorkController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => to_route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware(['guest', 'throttle:15,1'])->group(function () {
    Route::get('auth/google', [GoogleLoginController::class, 'redirect'])->name('google.redirect');
    Route::get('auth/google/callback', [GoogleLoginController::class, 'callback'])->name('google.callback');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('notifications', NotificationController::class)->name('notifications');
    Route::post('notifications/read', [NotificationController::class, 'markRead'])
        ->middleware('throttle:60,1')->name('notifications.read');
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('attend', [AttendanceController::class, 'scan'])->name('attendance.scan');
});

Route::middleware(['auth', 'verified', 'can:employee'])->group(function () {
    Route::post('attendance/access-code-requests', AccessCodeRequestController::class)
        ->middleware('throttle:10,1')->name('attendance.request-access-code');
    Route::post('attendance/access', [AttendanceController::class, 'access'])
        ->middleware('throttle:10,1')
        ->name('attendance.access');
    Route::post('attendance', [AttendanceController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('attendance.store');
    Route::get('attendance/receipts/{reference}', [AttendanceController::class, 'receipt'])
        ->whereUuid('reference')->middleware('throttle:30,1')->name('attendance.receipt');
    Route::get('attendance/history', [AttendanceController::class, 'history'])->name('attendance.history');
    Route::get('attendance/daily-time-record', [AttendanceController::class, 'dailyTimeRecord'])->name('attendance.daily-time-record');
    Route::get('attendance/daily-time-record/download', [AttendanceController::class, 'downloadDailyTimeRecord'])->name('attendance.download-daily-time-record');

    Route::get('outside-work/{outsideWork}/attachments/{attachment}', [OutsideWorkController::class, 'downloadAttachment'])
        ->scopeBindings()->name('outside-work.attachments.download');
    Route::post('outside-work/{outsideWork}/attachments', [OutsideWorkController::class, 'replaceAttachments'])
        ->middleware('throttle:10,1')->name('outside-work.attachments.replace');
    Route::get('outside-work', [OutsideWorkController::class, 'index'])->name('outside-work.index');
    Route::post('outside-work', [OutsideWorkController::class, 'store'])->name('outside-work.store');

    Route::get('corrections', [CorrectionRequestController::class, 'index'])->name('corrections.index');
    Route::post('corrections', [CorrectionRequestController::class, 'store'])->name('corrections.store');
});

require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
