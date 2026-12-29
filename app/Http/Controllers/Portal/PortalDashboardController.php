<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use App\Support\Attendance\AttendanceReport;
use App\Support\Attendance\ReportPeriods;
use App\Support\PayPeriods;
use App\Support\Payroll\Payslips;
use App\Support\TimeClock\TimeClock;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalDashboardController extends Controller
{
    use FindsPortalEmployee, ShowsLeaveBalances, SummarizesPayslips;

    private const int HOLIDAYS = 5;

    public function __invoke(Request $request): Response
    {
        $employee = $this->employee($request);
        $company = $employee->company;
        $schedule = $company->payrollSchedule;
        $today = PayPeriods::today();
        $payslip = Payslips::forEmployee($employee)->first();
        ['start' => $start, 'end' => $end] = ReportPeriods::current($company);
        $days = AttendanceReport::for($company, $start, $end)->days(collect([$employee]))[$employee->id];

        return Inertia::render('portal/dashboard', [
            'firstName' => $employee->first_name,
            'today' => $today->toDateString(),
            'timeClock' => TimeClock::forPortal($employee),
            'nextPayday' => $schedule === null ? null : PayPeriods::for($company, $schedule)->upcoming($today, 1)[0] ?? null,
            'payslip' => $payslip === null ? null : $this->payslipSummary($payslip),
            'balances' => $this->balances($employee),
            'attendance' => [
                'period' => compact('start', 'end'),
                'totals' => $days === [] ? null : AttendanceReport::sum($days),
            ],
            'holidays' => $company->holidays()->where('date', '>=', $today->toDateString())
                ->orderBy('date')->orderBy('id')->limit(self::HOLIDAYS)->get()
                ->map(fn (Holiday $holiday) => [
                    ...$holiday->only(['id', 'name', 'date']),
                    'type_label' => $holiday->type->label(),
                ]),
        ]);
    }
}
