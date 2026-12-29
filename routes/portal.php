<?php

use App\Http\Controllers\Employees\EmployeePhoneController;
use App\Http\Controllers\Employees\PortalAccessController;
use App\Http\Controllers\Portal\ClockPhoneController;
use App\Http\Controllers\Portal\InvitationController;
use App\Http\Controllers\Portal\PortalAttendanceController;
use App\Http\Controllers\Portal\PortalDashboardController;
use App\Http\Controllers\Portal\PortalLeaveController;
use App\Http\Controllers\Portal\PortalPayslipController;
use App\Http\Controllers\Portal\PortalProfileController;
use App\Http\Controllers\Portal\PunchController;
use App\Http\Middleware\EnsureCompanyOwner;
use App\Http\Middleware\EnsurePortalEmployee;
use Illuminate\Support\Facades\Route;

// KeepEmployeesInPortal lets employees open every route named portal.*, so
// the owner's routes below are named employees.portal.* instead.
// Each limit has a name, because limits without one are counted together.
Route::prefix('portal/invite/{token}')->name('portal.invite.')->group(function () {
    Route::get('/', [InvitationController::class, 'show'])->middleware('throttle:30,1,invite-show')->name('show');
    Route::post('/', [InvitationController::class, 'store'])->middleware('throttle:10,1,invite-store')->name('store');
});

Route::middleware(['auth', EnsurePortalEmployee::class])->prefix('portal')->name('portal.')->group(function () {
    Route::get('/', PortalDashboardController::class)->name('dashboard');
    Route::get('attendance', PortalAttendanceController::class)->name('attendance');
    Route::get('payslips', [PortalPayslipController::class, 'index'])->name('payslips.index');
    Route::get('payslips/{payslip}', [PortalPayslipController::class, 'show'])->whereNumber('payslip')->name('payslips.show');
    Route::get('payslips/{payslip}/pdf', [PortalPayslipController::class, 'download'])->whereNumber('payslip')
        ->middleware('throttle:30,1,portal-payslip')->name('payslips.download');

    Route::prefix('time-clock')->name('time-clock.')->group(function () {
        Route::post('phone/options', [ClockPhoneController::class, 'options'])->middleware('throttle:6,1,portal-phone-options')->name('phone.options');
        Route::post('phone', [ClockPhoneController::class, 'store'])->middleware('throttle:10,1,portal-phone')->name('phone.store');
        Route::post('options', [PunchController::class, 'options'])->middleware('throttle:20,1,portal-punch-options')->name('options');
        Route::post('/', [PunchController::class, 'store'])->middleware('throttle:20,1,portal-punch')->name('store');
    });

    Route::prefix('leave')->name('leave.')->group(function () {
        Route::get('/', [PortalLeaveController::class, 'index'])->name('index');
        Route::get('create', [PortalLeaveController::class, 'create'])->name('create');
        Route::get('preview', [PortalLeaveController::class, 'preview'])->middleware('throttle:120,1,portal-leave-preview')->name('preview');
        Route::post('/', [PortalLeaveController::class, 'store'])->middleware('throttle:20,1,portal-leave-store')->name('store');

        Route::whereNumber('leave')->group(function () {
            Route::get('{leave}', [PortalLeaveController::class, 'show'])->name('show');
            Route::post('{leave}/cancel', [PortalLeaveController::class, 'cancel'])->name('cancel');
            Route::get('{leave}/attachment', [PortalLeaveController::class, 'attachment'])->name('attachment');
        });
    });

    Route::get('profile', [PortalProfileController::class, 'edit'])->name('profile.edit');
    // POST, because browsers cannot upload the photo with PUT.
    Route::post('profile', [PortalProfileController::class, 'update'])->middleware('throttle:20,1,portal-profile')->name('profile.update');
    Route::put('profile/sign-in-email', [PortalProfileController::class, 'updateEmail'])->middleware('throttle:6,1,portal-email')->name('profile.email');
    Route::get('photo', [PortalProfileController::class, 'photo'])->name('photo');
});

Route::middleware(['auth', EnsureCompanyOwner::class])->prefix('employees/{employee}/portal')->name('employees.portal.')
    ->whereNumber('employee')->group(function () {
        Route::post('invitation', [PortalAccessController::class, 'invite'])->middleware('throttle:30,1,portal-invite')->name('invite');
        Route::delete('invitation', [PortalAccessController::class, 'revoke'])->name('revoke');
        Route::patch('/', [PortalAccessController::class, 'update'])->name('update');
        Route::delete('/', [PortalAccessController::class, 'destroy'])->name('destroy');
        Route::delete('phone', [EmployeePhoneController::class, 'destroy'])->name('phone.destroy');
    });
