<?php

use App\Http\Controllers\Leave\LeaveBalanceController;
use App\Http\Controllers\Leave\LeaveCalendarController;
use App\Http\Controllers\Leave\LeaveRequestController;
use App\Http\Controllers\Leave\LeaveSetupController;
use App\Http\Controllers\Leave\LeaveYearEndController;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class])->prefix('leave')->name('leave.')->group(function () {
    Route::get('calendar', LeaveCalendarController::class)->name('calendar');

    Route::prefix('requests')->name('requests.')->group(function () {
        Route::get('/', [LeaveRequestController::class, 'index'])->name('index');
        Route::get('create', [LeaveRequestController::class, 'create'])->name('create');
        Route::get('preview', [LeaveRequestController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
        Route::post('/', [LeaveRequestController::class, 'store'])->name('store');
        Route::post('approve', [LeaveRequestController::class, 'approveMany'])->name('approve-many');

        Route::whereNumber('leaveRequest')->group(function () {
            Route::get('{leaveRequest}', [LeaveRequestController::class, 'show'])->name('show');
            Route::post('{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->name('approve');
            Route::post('{leaveRequest}/decline', [LeaveRequestController::class, 'decline'])->name('decline');
            Route::post('{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])->name('cancel');
            Route::get('{leaveRequest}/attachment', [LeaveRequestController::class, 'attachment'])->name('attachment');
        });
    });

    Route::prefix('balances')->name('balances.')->group(function () {
        Route::get('/', [LeaveBalanceController::class, 'index'])->name('index');
        Route::get('set-up', [LeaveSetupController::class, 'show'])->name('set-up');
        Route::post('set-up', [LeaveSetupController::class, 'store'])->name('set-up.store');
        Route::get('close-year', [LeaveYearEndController::class, 'show'])->name('close-year');
        Route::post('close-year', [LeaveYearEndController::class, 'store'])->name('close-year.store');

        Route::whereNumber('employee')->group(function () {
            Route::get('{employee}', [LeaveBalanceController::class, 'show'])->name('show');
            Route::post('{employee}/adjustments', [LeaveBalanceController::class, 'adjust'])->name('adjust');
        });
    });
});
