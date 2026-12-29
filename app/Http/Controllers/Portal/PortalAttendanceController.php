<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\Attendance\AttendanceReport;
use App\Support\Attendance\DaySchedule;
use App\Support\Attendance\PlannedDays;
use App\Support\Attendance\ReportPeriods;
use App\Support\PayPeriods;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalAttendanceController extends Controller
{
    use FindsPortalEmployee;

    /**
     * Show the employee's own days, one cut-off at a time. The owner's remarks
     * are not sent.
     */
    public function __invoke(Request $request): Response
    {
        $employee = $this->employee($request);
        $company = $employee->company;
        $cutoffs = ReportPeriods::recent($company);
        $from = $request->query('from');
        $period = array_find($cutoffs, fn (array $cutoff) => $cutoff['start'] === $from) ?? ReportPeriods::current($company);
        $days = AttendanceReport::for($company, $period['start'], $period['end'])->days(collect([$employee]))[$employee->id];

        $today = PayPeriods::today();
        $upcoming = PlannedDays::for($company, collect([$employee]), $today->toDateString(), $today->addDays(13)->toDateString())[$employee->id];

        return Inertia::render('portal/attendance', [
            'today' => $today->toDateString(),
            'upcoming' => collect($upcoming)->filter()
                ->map(fn (DaySchedule $day, string $date) => ['date' => $date, 'schedule' => $day->toArray()])->values(),
            'period' => $period,
            'cutoffs' => $cutoffs,
            'totals' => AttendanceReport::sum($days),
            'days' => array_map(fn (array $day, int $index) => [
                'id' => $index + 1,
                'date' => $day['date'],
                'schedule' => $day['schedule']->toArray(),
                'record' => $day['record'] === null ? null : [
                    ...$day['record']->only([
                        'time_in', 'break_out', 'break_in', 'time_out', 'worked_minutes', 'late_minutes',
                        'undertime_minutes', 'overtime_minutes',
                    ]),
                    'status_label' => $day['record']->status->label(),
                    'overtime_status' => $day['record']->overtime_status?->value,
                    'is_incomplete' => $day['record']->isIncomplete(),
                ],
            ], $days, array_keys($days)),
        ]);
    }
}
