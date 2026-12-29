<?php

use App\Http\Controllers\Company\CompanyProfileController;
use App\Http\Controllers\Company\DepartmentController;
use App\Http\Controllers\Company\HolidayController;
use App\Http\Controllers\Company\LeaveTypeController;
use App\Http\Controllers\Company\PayrollScheduleController;
use App\Http\Controllers\Company\PositionController;
use App\Http\Controllers\Company\SalaryGradeController;
use App\Http\Controllers\Company\TimeClockController;
use App\Http\Controllers\Company\WorkShiftController;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('company')->name('company.')->group(function () {
    Route::get('profile', [CompanyProfileController::class, 'edit'])->name('profile.edit');
    // POST, because browsers cannot upload the logo with PUT.
    Route::post('profile', [CompanyProfileController::class, 'update'])->name('profile.update');
    Route::get('logo', [CompanyProfileController::class, 'logo'])->name('logo');

    Route::middleware(EnsureCompanyOwner::class)->group(function () {
        $actions = ['index', 'store', 'update', 'destroy'];

        Route::post('departments/presets', [DepartmentController::class, 'storePresets'])->name('departments.presets');
        Route::resource('departments', DepartmentController::class)->only($actions);
        Route::post('positions/presets', [PositionController::class, 'storePresets'])->name('positions.presets');
        Route::resource('positions', PositionController::class)->only($actions);
        Route::post('salary-grades/presets', [SalaryGradeController::class, 'storePresets'])->name('salary-grades.presets');
        Route::resource('salary-grades', SalaryGradeController::class)->only($actions);
        Route::post('work-shifts/presets', [WorkShiftController::class, 'storePresets'])->name('work-shifts.presets');
        Route::resource('work-shifts', WorkShiftController::class)->only($actions);

        Route::post('holidays/presets', [HolidayController::class, 'storePresets'])->name('holidays.presets');
        Route::resource('holidays', HolidayController::class)->only($actions);

        Route::post('leave-types/presets', [LeaveTypeController::class, 'storePresets'])->name('leave-types.presets');
        Route::resource('leave-types', LeaveTypeController::class)->only($actions);

        Route::get('payroll-schedule', [PayrollScheduleController::class, 'edit'])->name('payroll-schedule.edit');
        Route::put('payroll-schedule', [PayrollScheduleController::class, 'update'])->name('payroll-schedule.update');
        Route::post('payroll-schedule/preview', [PayrollScheduleController::class, 'preview'])->name('payroll-schedule.preview');

        Route::get('time-clock', [TimeClockController::class, 'edit'])->name('time-clock.edit');
        Route::put('time-clock', [TimeClockController::class, 'update'])->name('time-clock.update');
    });
});
