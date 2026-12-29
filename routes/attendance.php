<?php

use App\Http\Controllers\Attendance\AttendanceReportController;
use App\Http\Controllers\Attendance\ClockPunchController;
use App\Http\Controllers\Attendance\DailyAttendanceController;
use App\Http\Controllers\Attendance\OvertimeController;
use App\Http\Controllers\Attendance\ShiftAssignmentController;
use App\Http\Controllers\Attendance\ShiftShuffleController;
use App\Http\Controllers\Attendance\WeeklyScheduleController;
use App\Http\Middleware\EnsureCompanyOwner;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureCompanyOwner::class])->prefix('attendance')->name('attendance.')->group(function () {
    Route::redirect('/', '/attendance/daily');

    Route::get('daily', [DailyAttendanceController::class, 'show'])->name('daily.show');
    Route::put('daily', [DailyAttendanceController::class, 'update'])->name('daily.update');

    Route::get('overtime', [OvertimeController::class, 'index'])->name('overtime.index');
    Route::patch('overtime', [OvertimeController::class, 'update'])->name('overtime.update');

    Route::get('time-clock', [ClockPunchController::class, 'index'])->name('time-clock.index');
    Route::patch('time-clock/{punch}', [ClockPunchController::class, 'review'])->whereNumber('punch')->name('time-clock.review');

    Route::get('shifts', [ShiftAssignmentController::class, 'index'])->name('shifts.index');
    Route::post('shifts', [ShiftAssignmentController::class, 'store'])->name('shifts.store');
    Route::get('shifts/shuffle', [ShiftShuffleController::class, 'create'])->name('shifts.shuffle.create');
    Route::post('shifts/shuffle/preview', [ShiftShuffleController::class, 'preview'])->middleware('throttle:120,1,shift-preview')->name('shifts.shuffle.preview');
    Route::post('shifts/shuffle', [ShiftShuffleController::class, 'store'])->middleware('throttle:20,1,shift-shuffle')->name('shifts.shuffle.store');
    Route::get('shifts/week', [WeeklyScheduleController::class, 'index'])->name('shifts.week.show');
    Route::get('shifts/week/pdf', [WeeklyScheduleController::class, 'download'])->middleware('throttle:20,1,shift-week')->name('shifts.week.pdf');

    Route::get('reports', [AttendanceReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [AttendanceReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');
    Route::get('reports/{employee}', [AttendanceReportController::class, 'show'])->whereNumber('employee')->name('reports.show');
});
