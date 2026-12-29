<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\BusinessType;
use App\Enums\HalfDay;
use App\Enums\OvertimeStatus;
use App\Enums\PayrollRunType;
use App\Enums\Plan;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollPayItem;
use App\Models\PayrollProfile;
use App\Models\PayrollRun;
use App\Models\PayrollSchedule;
use App\Models\User;
use App\Support\Attendance\DailySheet;
use App\Support\Attendance\DaySchedule;
use App\Support\Attendance\ShiftPlanner;
use App\Support\CommonLeaveTypes;
use App\Support\Leave\LeaveDesk;
use App\Support\Leave\LeaveSetup;
use App\Support\PayPeriods;
use App\Support\Payroll\LoanLedger;
use App\Support\Payroll\PayCalendar;
use App\Support\Payroll\PayrollRuns;
use App\Support\PhilippineHolidays;
use App\Support\Portal\PortalAccess;
use App\Support\Presets\DepartmentPresets;
use App\Support\Presets\PositionPresets;
use App\Support\Presets\SalaryGradePresets;
use App\Support\Presets\WorkShiftPresets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A made-up company to try every page with, apart from any real company:
 *
 *     php artisan db:seed --class=DemoSeeder
 *
 * Payrolls, leave and loans go through the same code as the pages, so the
 * figures are the ones the app computes. All or nothing is saved.
 */
class DemoSeeder extends Seeder
{
    public const string OWNER = 'demo@kinsena.test';

    public const string EMPLOYEE = 'employee@kinsena.test';

    /** For local use only: this seeder does not run in production. */
    public const string PASSWORD = 'kinsena-demo-2026';

    private const string FROM = '2026-10-01';

    /**
     * Name, position, pay type, pay, hired, employment, shift.
     */
    private const array PEOPLE = [
        ['Liza', 'Manalo', 'operations-manager', 'monthly', '62000', '2021-03-01', 'regular', 'office-hours'],
        ['Ramon', 'Dizon', 'operations-assistant', 'monthly', '23500', '2023-06-05', 'regular', 'office-hours'],
        ['Grace', 'Uy', 'hr-officer', 'monthly', '31000', '2022-01-10', 'regular', 'office-hours'],
        ['Noel', 'Bautista', 'operations-assistant', 'daily', '750', '2024-02-12', 'regular', 'office-hours'],
        ['Tess', 'Aquino', 'bookkeeper', 'monthly', '29500', '2022-08-15', 'regular', 'office-hours'],
        ['Marco', 'Peña', 'sales-representative', 'monthly', '27000', '2023-11-06', 'regular', 'office-hours'],
        ['Joy', 'Santiago', 'sales-representative', 'monthly', '26000', '2024-04-01', 'regular', 'mid-shift'],
        ['Paolo', 'Reyes', 'customer-service-representative', 'monthly', '22000', '2024-09-02', 'regular', 'mid-shift'],
        ['Ana', 'Villanueva', 'customer-service-representative', 'monthly', '21500', '2025-01-13', 'regular', 'mid-shift'],
        ['Dante', 'Flores', 'operations-assistant', 'daily', '695', '2025-05-19', 'contractual', 'office-hours'],
        ['Rhea', 'Mercado', 'administrative-assistant', 'monthly', '21000', '2025-03-03', 'regular', 'office-hours'],
        ['Victor', 'Lim', 'general-manager', 'monthly', '95000', '2019-07-01', 'regular', 'office-hours'],
        ['Carla', 'Ignacio', 'customer-service-representative', 'hourly', '110', '2025-10-06', 'part_time', 'mid-shift'],
        ['Benjie', 'Torres', 'sales-representative', 'monthly', '25000', '2026-11-16', 'probationary', 'office-hours'],
        // Resigned during the period.
        ['Irene', 'Navarro', 'administrative-assistant', 'monthly', '20500', '2024-05-06', 'regular', 'office-hours'],
    ];

    private Company $company;

    private User $owner;

    /** @var array<string, Employee> By first name */
    private array $people = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data is not for production.');
        }

        if (User::query()->whereIn('email', [self::OWNER, self::EMPLOYEE])->exists()) {
            $this->command->warn('The demo company is already there, so nothing was added.');

            return;
        }

        try {
            DB::transaction(function (): void {
                $this->setUpCompany();
                $this->hire();
                $this->fileLeave();
                $this->recordAttendance();
                $this->addLoansAndExtras();
                $this->runPayrolls();
                $this->fileRecentLeave();
                $this->openPortal();
            });
        } finally {
            Carbon::setTestNow();
            Auth::forgetUser();
        }

        $this->command->info('Demo company added. Owner: '.self::OWNER.', employee: '.self::EMPLOYEE.', password: '.self::PASSWORD);
    }

    private function setUpCompany(): void
    {
        $this->owner = new User(['name' => 'Demo Owner', 'email' => self::OWNER, 'password' => self::PASSWORD]);
        $this->owner->startTrial(Plan::Professional)->save();
        // The audit log and the payroll history name the signed-in user.
        Auth::setUser($this->owner);

        $this->company = (new Company)->forceFill([
            'owner_id' => $this->owner->id, 'name' => 'Bayanihan Demo Services Inc.', 'trade_name' => 'Bayanihan Demo',
            'business_type' => BusinessType::Services, 'tin' => '000000001000', 'sss_number' => '0000000001',
            'philhealth_number' => '000000000001', 'pagibig_number' => '000000000001',
            'address' => '1 Sample Street', 'city' => 'Quezon City', 'province' => 'Metro Manila', 'zip_code' => '1100',
            'email' => 'office@kinsena.test', 'phone' => '0280000000', 'work_days_per_year' => '261',
        ]);
        $this->company->save();
        $this->owner->company()->associate($this->company)->save();

        $departments = $grades = [];

        foreach (DepartmentPresets::for(BusinessType::Services) as $preset) {
            $departments[$preset->key] = $this->company->departments()->create($preset->values)->id;
        }

        foreach (SalaryGradePresets::all() as $preset) {
            $grades[$preset->key] = $this->company->salaryGrades()->create($preset->values)->id;
        }

        foreach (PositionPresets::for(BusinessType::Services) as $preset) {
            $this->company->positions()->create([
                ...$preset->values,
                'department_id' => $departments[Str::after($preset->values['department_id'], PositionPresets::NEW_PREFIX)],
                'salary_grade_id' => $grades[Str::after($preset->values['salary_grade_id'], PositionPresets::NEW_PREFIX)],
            ]);
        }

        foreach (WorkShiftPresets::for(BusinessType::Services) as $preset) {
            $this->company->workShifts()->create($preset->values);
        }

        foreach (PhilippineHolidays::allPresets() as $preset) {
            $this->withPresetKey($this->company->holidays()->make($preset->values), $preset->key);
        }

        foreach (CommonLeaveTypes::presets() as $preset) {
            $this->withPresetKey($this->company->leaveTypes()->make($preset->values), $preset->key);
        }

        $this->company->payrollSchedule()->create(PayrollSchedule::defaults());
    }

    private function withPresetKey(Holiday|LeaveType $record, string $key): void
    {
        if (Schema::hasColumn($record->getTable(), 'preset_key')) {
            $record->forceFill(['preset_key' => $key]);
        }

        $record->save();
    }

    private function hire(): void
    {
        $positions = $this->company->positions()->get()->keyBy(fn ($position) => Str::slug($position->title));
        $shifts = $this->company->workShifts()->get()->keyBy(fn ($shift) => Str::slug($shift->name));

        foreach (self::PEOPLE as $index => [$first, $last, $position, $type, $pay, $hired, $employment, $shift]) {
            $number = $index + 1;
            $position = $positions->get($position) ?? throw new RuntimeException("No position {$position}.");
            $employee = $this->company->employees()->create([
                'department_id' => $position->department_id, 'position_id' => $position->id,
                'employee_number' => sprintf('DEMO-%03d', $number), 'first_name' => $first, 'last_name' => $last,
                'email' => Str::slug("{$first} {$last}", '.').'@kinsena.test', 'phone' => sprintf('0900000%04d', $number),
                'address' => "{$number} Sample Street", 'city' => 'Quezon City', 'province' => 'Metro Manila', 'zip_code' => '1100',
                'date_hired' => $hired, 'employment_status' => $employment,
                'regularized_on' => $employment === 'regular' ? CarbonImmutable::parse($hired)->addMonths(6)->toDateString() : null,
                'status' => $first === 'Irene' ? 'resigned' : 'active', 'end_date' => $first === 'Irene' ? '2026-11-13' : null,
                'tin' => sprintf('%012d', $number * 1000), 'sss_number' => sprintf('%010d', $number),
                'philhealth_number' => sprintf('%012d', $number), 'pagibig_number' => sprintf('%012d', $number),
                'salary_type' => $type, 'basic_pay' => $pay,
                'bank_name' => 'Sample Bank', 'bank_account_name' => "{$first} {$last}", 'bank_account_number' => sprintf('%010d', $number),
            ]);
            ShiftPlanner::assign($this->company, [$employee->id], $shifts[$shift], max($hired, self::FROM));
            $this->people[$first] = $employee;

            // Managers earn no overtime or holiday premiums.
            if (in_array($first, ['Liza', 'Victor'], true)) {
                (new PayrollProfile)->forceFill([
                    'company_id' => $this->company->id, 'employee_id' => $employee->id,
                    'is_minimum_wage_earner' => false, 'earns_premiums' => false,
                ])->save();
            }
        }

        $rows = [];

        foreach (LeaveSetup::proposals($this->company, 2026) as $row) {
            if ($row['selected']) {
                $rows[] = ['employee_id' => $row['employee_id'], 'leave_type_id' => $row['leave_type_id'], 'days' => $row['days']];
            }
        }

        LeaveSetup::save($this->company, 2026, $rows);
    }

    private function fileLeave(): void
    {
        $this->leave('Marco', 'Vacation leave', '2026-10-19', '2026-10-20', 'Family trip');
        $this->leave('Ana', 'Sick leave', '2026-10-27', '2026-10-27', 'Fever');
        $this->leave('Tess', 'Vacation leave', '2026-11-11', '2026-11-11', 'Bank errand', HalfDay::Morning);
        $this->leave('Noel', 'Vacation leave', '2026-11-19', '2026-11-20', 'Trip to the province');
        $this->leave('Paolo', 'Leave without pay', '2026-12-03', '2026-12-04', 'Personal');
        $this->leave('Grace', 'Vacation leave', '2026-12-21', '2026-12-22', 'Holiday trip');
    }

    /**
     * Requests to decide on, and ones already decided. After the attendance,
     * because they are for days to come.
     */
    private function fileRecentLeave(): void
    {
        // The days that remain in the year depend on when this is run.
        foreach ([['Ramon', 'Vacation leave', 'approve'], ['Joy', 'Vacation leave', null], ['Rhea', 'Sick leave', null], ['Liza', 'Vacation leave', 'decline']] as [$name, $type, $decision]) {
            $this->leave($name, $type, '2026-12-29', '2026-12-29', 'Year-end errand', decision: $decision);
        }
    }

    private function leave(string $name, string $type, string $start, string $end, string $reason, ?HalfDay $half = null, ?string $decision = 'approve'): void
    {
        $type = $this->company->leaveTypes()->get()->first(fn (LeaveType $leave) => strcasecmp($leave->name, $type) === 0)
            ?? throw new RuntimeException("No leave type {$type}.");
        $request = LeaveDesk::file(
            $this->company, $this->people[$name], $type,
            ['start_date' => $start, 'end_date' => $end, 'reason' => $reason], $half, null, $this->owner,
        );

        match ($decision) {
            'approve' => LeaveDesk::approve(LeaveRequest::query()->findOrFail($request->id), $this->owner),
            'decline' => LeaveDesk::decline(LeaveRequest::query()->findOrFail($request->id), $this->owner, 'Two others are away on that day.'),
            default => null,
        };
    }

    private function recordAttendance(): void
    {
        $today = PayPeriods::today();

        for ($day = CarbonImmutable::parse(self::FROM); $day->toDateString() <= $today->toDateString(); $day = $day->addDay()) {
            $date = $day->toDateString();
            $sheet = DailySheet::for($this->company, $date);
            $now = DailySheet::minutesNow($date);

            foreach ($this->people as $name => $employee) {
                if (! $sheet->employees->has($employee->id)) {
                    continue;
                }

                $schedule = $sheet->plan($employee->id);
                $entry = $this->entry($name, $date, $schedule);

                // Times that have not come yet are left empty, as on the page.
                if (isset($entry['time_in']) && self::minutes($entry['time_in']) > $now) {
                    continue;
                }

                if (isset($entry['time_out']) && self::minutes($entry['time_out']) > $now) {
                    $entry['time_out'] = null;
                }

                $record = (new AttendanceRecord(['company_id' => $this->company->id, 'employee_id' => $employee->id, 'work_date' => $date]))
                    ->enter($schedule, $entry);

                // Overtime of the current cut-off still waits for a decision.
                if ($record->overtime_status !== null && $date <= '2026-12-15') {
                    $record->forceFill(['overtime_status' => OvertimeStatus::Approved, 'overtime_decided_at' => $day->addDay()]);
                }

                $record->save();
            }
        }
    }

    /**
     * What one person did on one day. The same every time this is run.
     *
     * @return array{status: string, time_in?: string|null, time_out?: string|null, remarks?: string|null}
     */
    private function entry(string $name, string $date, DaySchedule $schedule): array
    {
        $isHoliday = $schedule->holidayType?->isNonWorking() === true;

        if ($schedule->isRestDay) {
            return ['status' => AttendanceStatus::RestDay->value];
        }

        if ($schedule->leaveName !== null && ! $schedule->isHalfDayLeave) {
            return ['status' => AttendanceStatus::OnLeave->value];
        }

        // Two people keep the phones open on Bonifacio Day.
        if ($isHoliday && ! ($date === '2026-11-30' && in_array($name, ['Ramon', 'Noel'], true))) {
            return ['status' => AttendanceStatus::Holiday->value];
        }

        $luck = crc32("{$name} {$date}") % 100;

        if ($luck < 2 && ! $isHoliday) {
            return ['status' => AttendanceStatus::Absent->value, 'remarks' => 'No notice'];
        }

        $start = self::minutes((string) $schedule->startsAt);
        $end = self::minutes((string) $schedule->endsAt);

        if ($schedule->isHalfDayLeave) {
            return ['status' => AttendanceStatus::Present->value, 'time_in' => self::clock($start + 300), 'time_out' => self::clock($end)];
        }

        return [
            'status' => AttendanceStatus::Present->value,
            'time_in' => self::clock($start + ($luck < 10 ? 5 + $luck * 2 : -($luck % 12))),
            'time_out' => self::clock(match (true) {
                $luck >= 92 => $end + 120,
                $luck >= 89 => $end - 45,
                default => $end,
            }),
        ];
    }

    private static function minutes(string $clock): int
    {
        return (int) substr($clock, 0, 2) * 60 + (int) substr($clock, 3, 2);
    }

    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function addLoansAndExtras(): void
    {
        foreach ([
            ['Ramon', 'cash_advance', null, '3000', '1000', '2026-10-01'],
            ['Tess', 'sss_loan', null, '24000', '1000', '2026-10-01'],
            ['Marco', 'company_loan', 'Laptop loan', '18000', '1500', '2026-11-01'],
        ] as [$name, $type, $label, $amount, $amortization, $start]) {
            LoanLedger::open($this->company->id, [
                'employee_id' => $this->people[$name]->id, 'type' => $type, 'label' => $label,
                'amount' => $amount, 'amortization' => $amortization, 'starts_on' => $start, 'is_paused' => false,
            ]);
        }

        foreach ([
            ['Liza', 'allowance', 'Transportation allowance', '1500', 'taxable', true, '2026-10-01'],
            ['Joy', 'allowance', 'Meal allowance', '750', 'taxable', true, '2026-10-01'],
            ['Marco', 'bonus', 'Sales incentive', '5000', 'benefit', false, '2026-12-10'],
        ] as [$name, $kind, $label, $amount, $tax, $repeats, $start]) {
            $this->company->hasMany(PayrollPayItem::class)->create([
                'employee_id' => $this->people[$name]->id, 'kind' => $kind, 'label' => $label, 'amount' => $amount,
                'tax_treatment' => $tax, 'is_recurring' => $repeats, 'starts_on' => $start, 'ends_on' => null,
            ]);
        }
    }

    /**
     * Finished cut-offs are paid. The current one stays a draft, to try the
     * steps with.
     */
    private function runPayrolls(): void
    {
        $schedule = $this->company->payrollSchedule()->firstOrFail();
        $today = PayPeriods::today()->toDateString();

        foreach (PayCalendar::between($this->company, $schedule, self::FROM, '2026-12-31') as $period) {
            if ($period['start'] > $today) {
                continue;
            }

            if ($period['end'] === '2026-12-31' && $today >= '2026-12-22') {
                $year = ['start' => '2026-01-01', 'end' => '2026-12-31', 'payday' => '2026-12-22', 'month' => '2026-12', 'position' => 1, 'periods' => 1];
                $this->pay($this->create(PayrollRunType::ThirteenthMonth, $year));
            }

            $isDone = $period['end'] < $today;
            $run = $this->create(PayrollRunType::Regular, $period, $isDone);

            if ($isDone) {
                $this->pay($run);
            }
        }
    }

    /**
     * @param  array{start: string, end: string, payday: string, month: string, position: int, periods: int}  $period
     */
    private function create(PayrollRunType $type, array $period, bool $isPast = true): PayrollRun
    {
        // So that the history shows the dates these steps would have had.
        Carbon::setTestNow($isPast ? CarbonImmutable::parse($period['payday'].' 18:00', PayPeriods::TIMEZONE)->utc() : null);

        return PayrollRuns::create($this->company, $this->owner, $type, $period, $period['payday']);
    }

    private function pay(PayrollRun $run): void
    {
        PayrollRuns::submit($run, $this->owner);
        PayrollRuns::approve($run->refresh(), $this->owner);
        PayrollRuns::pay($run->refresh(), $this->owner);
        Carbon::setTestNow();
    }

    private function openPortal(): void
    {
        $link = PortalAccess::invite($this->people['Ramon'], $this->owner);
        PortalAccess::accept(basename((string) $link), self::EMPLOYEE, self::PASSWORD)
            ?? throw new RuntimeException('The portal login was not made.');
    }
}
