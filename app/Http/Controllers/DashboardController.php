<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\PayFrequency;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\PayrollSchedule;
use App\Support\Attendance\DailySheet;
use App\Support\MonthlyPay;
use App\Support\PayPeriods;
use App\Support\Payroll\DashboardPayroll;
use App\Support\PayrollEstimate;
use App\Support\SetupProgress;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Show where the company stands. Without a company nothing is queried, so
     * the page also works for new accounts.
     */
    public function __invoke(Request $request): Response
    {
        $company = $request->user()->company;
        $today = PayPeriods::today();
        // Pay is for the owner only, like the employee pages.
        $managesCompany = $company === null || $company->isOwnedBy($request->user());
        $payroll = $managesCompany ? PayrollEstimate::for($company) : null;
        $approved = DashboardPayroll::for($managesCompany ? $company : null, $today);
        $holidays = $this->holidays($company, $today);
        $schedule = $company?->payrollSchedule;
        $periods = $schedule === null ? [] : $this->periods($schedule, $holidays, $today);

        return Inertia::render('dashboard', [
            'today' => $today->toDateString(),
            'setup' => $managesCompany ? SetupProgress::steps($company) : null,
            'payroll' => $payroll,
            'approved' => [
                'month' => $approved->thisMonth(),
                'costs' => $approved->months(),
                'payslips' => $approved->latestPayslips(array_column($payroll->employees ?? [], 'id')),
            ],
            'attendance' => $managesCompany && $company !== null ? $this->attendance($company, $today->toDateString()) : null,
            'nextPayday' => array_find($periods, fn (array $period) => $period['payday'] >= $today->toDateString()),
            'cutoffs' => $schedule === null ? [] : $this->cutoffs($schedule, $periods, $today, $payroll, $approved),
            'holidays' => $holidays->map(fn (Holiday $holiday) => [
                ...$holiday->only(['id', 'name', 'date', 'type']),
                'typeLabel' => $holiday->type->label(),
            ]),
            'paydays' => array_column($periods, 'payday'),
        ]);
    }

    /**
     * Count what is recorded for today. Null until something is.
     *
     * @return array{present: int, late: int, absent: int, onLeave: int, off: int, total: int}|null
     */
    private function attendance(Company $company, string $today): ?array
    {
        // The dashboard also works before the attendance tables are migrated.
        if (! Schema::hasTable('attendance_records')) {
            return null;
        }

        $records = $company->hasMany(AttendanceRecord::class)->where('work_date', $today)->get(['id', 'status', 'late_minutes']);

        if ($records->isEmpty()) {
            return null;
        }

        $count = fn (AttendanceStatus ...$statuses) => $records->whereIn('status', $statuses)->count();
        $late = $records->where('late_minutes', '>', 0)->count();

        return [
            // On time only, so that nobody is counted twice.
            'present' => $count(AttendanceStatus::Present) - $late,
            'late' => $late,
            'absent' => $count(AttendanceStatus::Absent),
            'onLeave' => $count(AttendanceStatus::OnLeave),
            'off' => $count(AttendanceStatus::RestDay, AttendanceStatus::Holiday),
            'total' => max($records->count(), DailySheet::employedDuring($company, $today, $today)->count()),
        ];
    }

    /**
     * Get the holidays of this year and next year, the range of the calendar.
     *
     * @return Collection<int, Holiday>
     */
    private function holidays(?Company $company, CarbonImmutable $today): Collection
    {
        return $company === null
            ? new Collection
            : $company->holidays()
                ->whereBetween('date', [
                    $today->startOfYear()->toDateString(),
                    $today->addYear()->endOfYear()->toDateString(),
                ])
                ->orderBy('date')->orderBy('id')
                ->get(['id', 'name', 'date', 'type'])
                ->toBase();
    }

    /**
     * Get the periods paid this year and next year.
     *
     * @param  Collection<int, Holiday>  $holidays
     * @return list<array{start: string, end: string, payday: string, usualPayday: string, movedFor: string|null}>
     */
    private function periods(PayrollSchedule $schedule, Collection $holidays, CarbonImmutable $today): array
    {
        /** @var array<string, string> $closedDays */
        $closedDays = $holidays
            ->filter(fn (Holiday $holiday) => $holiday->type->isNonWorking())
            ->pluck('name', 'date')
            ->all();
        $lastDay = $today->addYear()->endOfYear()->toDateString();

        // Two years hold at most 106 weekly paydays.
        return array_values(array_filter(
            (new PayPeriods($schedule, $closedDays))->upcoming($today->startOfYear(), 106),
            fn (array $period) => $period['payday'] <= $lastDay,
        ));
    }

    /**
     * Get the periods with a cut-off or payday this month. They carry the net
     * pay of their approved payroll, or their share of the estimate. A weekly
     * schedule has no share, as a month does not divide into equal ones.
     *
     * @param  list<array{start: string, end: string, payday: string, usualPayday: string, movedFor: string|null}>  $periods
     * @return list<array{start: string, end: string, payday: string, usualPayday: string, movedFor: string|null, net: string|null, isApproved: bool}>
     */
    private function cutoffs(PayrollSchedule $schedule, array $periods, CarbonImmutable $today, ?PayrollEstimate $payroll, DashboardPayroll $approved): array
    {
        $month = $today->format('Y-m');
        $shares = match (true) {
            $payroll === null, $schedule->frequency === PayFrequency::Weekly => [null, null],
            $schedule->frequency === PayFrequency::SemiMonthly => MonthlyPay::halves($payroll->net),
            default => [$payroll->net, $payroll->net],
        };
        $thisMonth = array_values(array_filter(
            $periods,
            fn (array $period) => str_starts_with($period['payday'], $month) || str_starts_with($period['end'], $month),
        ));

        return array_map(
            function (array $period, int $index) use ($approved, $shares): array {
                $net = $approved->netFor($period['start'], $period['end']);

                return [...$period, 'net' => $net ?? $shares[$index % 2], 'isApproved' => $net !== null];
            },
            $thisMonth,
            array_keys($thisMonth),
        );
    }
}
