<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Models\Company;
use App\Models\Employee;
use App\Support\Attendance\AttendanceReport;
use App\Support\Attendance\DailySheet;
use App\Support\Attendance\ReportPeriods;
use App\Support\Audit\Audit;
use App\Support\Reports\ReportFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceReportController extends Controller
{
    use ListsEmployees;

    /**
     * Longest period of one report, so that it loads quickly.
     */
    private const int MAX_DAYS = 93;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        [$start, $end, $error] = $this->period($request, $company);
        $filters = $this->reportFilters($request);
        $query = $this->employees($company, $filters, $start, $end)->with('department:id,name');

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request, $query, ['last_name', 'employee_number'], fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->listName(),
                'photo_url' => $employee->photoUrl(),
                'department' => $employee->department?->name,
            ],
        );
        $totals = AttendanceReport::for($company, $start, $end)
            ->totals($company->employees()->whereKey($rows->pluck('id'))->get()->toBase());

        return Inertia::render('attendance/reports', [
            'employees' => $rows->through(fn (array $row) => [...$row, 'totals' => $totals[$row['id']]]),
            'hasEmployees' => $rows->total() > 0 || $company->employees()->exists(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            ...$this->periodProps($company, $start, $end, $error),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    /**
     * Show every day of one employee.
     */
    public function show(Request $request, Employee $employee): Response
    {
        $company = $this->company($request);
        [$start, $end, $error] = $this->period($request, $company);
        $days = AttendanceReport::for($company, $start, $end)->days(collect([$employee]))[$employee->id];

        return Inertia::render('attendance/employee', [
            'employee' => [
                ...$employee->only(['id', 'employee_number']),
                'name' => $employee->fullName(),
                'photo_url' => $employee->photoUrl(),
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
            ],
            'totals' => AttendanceReport::sum($days),
            'days' => array_map(fn (array $day, int $index) => [
                'id' => $index + 1,
                'date' => $day['date'],
                'schedule' => $day['schedule']->toArray(),
                'record' => $day['record'] === null ? null : [
                    ...$day['record']->only([
                        'time_in', 'break_out', 'break_in', 'time_out', 'remarks', 'worked_minutes', 'late_minutes',
                        'undertime_minutes', 'overtime_minutes',
                    ]),
                    'status' => $day['record']->status->value,
                    'status_label' => $day['record']->status->label(),
                    'overtime_status' => $day['record']->overtime_status?->value,
                    'is_incomplete' => $day['record']->isIncomplete(),
                ],
            ], $days, array_keys($days)),
            ...$this->periodProps($company, $start, $end, $error),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $company = $this->company($request);
        [$start, $end] = $this->period($request, $company);
        $format = $this->filter($request, 'format') === 'csv' ? 'csv' : 'xlsx';
        $employees = $this->employees($company, $this->reportFilters($request), $start, $end)
            ->with('department:id,name')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get();

        $report = AttendanceReport::for($company, $start, $end);
        $isPdf = $this->filter($request, 'format') === 'pdf';

        Audit::record(
            AuditModule::Reports, AuditAction::Exported,
            'Exported attendance for '.CarbonImmutable::parse($start)->format('j M Y').' to '.CarbonImmutable::parse($end)->format('j M Y')
                .' to '.($isPdf ? 'PDF' : ($format === 'csv' ? 'CSV' : 'Excel')).'.',
        );

        if ($isPdf) {
            $filters = $this->reportFilters($request);
            $table = $report->table($employees->toBase(), $request->boolean('daily'));
            $department = $filters['department'] === null ? null : $company->departments()->find((int) $filters['department'])?->name;

            return ReportFile::download(
                $table, 'pdf', $company->name,
                $request->boolean('daily') ? 'Daily attendance' : 'Attendance',
                array_values(array_filter([
                    CarbonImmutable::parse($start)->format('j F Y').' to '.CarbonImmutable::parse($end)->format('j F Y'),
                    $department === null ? null : "Department: {$department}.",
                    $filters['search'] === null ? null : "Search: {$filters['search']}.",
                    $table->note,
                ])),
                "attendance-{$start}-to-{$end}",
            );
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'att');
        $report->export($path, $format, $employees, $request->boolean('daily'));

        return response()->download($path, "attendance-{$start}-to-{$end}.{$format}", [
            'Content-Type' => $format === 'csv'
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->setPrivate()->deleteFileAfterSend();
    }

    /**
     * @return array{search: string|null, department: string|null}
     */
    private function reportFilters(Request $request): array
    {
        return ['search' => $this->filter($request, 'search'), 'department' => $this->filter($request, 'department')];
    }

    /**
     * @param  array{search: string|null, department: string|null}  $filters
     * @return HasMany<Employee, Company>
     */
    private function employees(Company $company, array $filters, string $start, string $end): HasMany
    {
        return $this->filteredEmployees($company, [...$filters, 'position' => null, 'employment' => null, 'status' => 'any'])
            ->whereIn('id', DailySheet::employedDuring($company, $start, $end)->select('id'));
    }

    /**
     * Read the period from the address, or use the current cut-off.
     *
     * @return array{string, string, string|null} Start, end, and why the asked period was not used
     */
    private function period(Request $request, Company $company): array
    {
        ['start' => $start, 'end' => $end] = ReportPeriods::current($company);
        $from = $this->filter($request, 'from');
        $to = $this->filter($request, 'to');

        if ($from === null && $to === null) {
            return [$start, $end, null];
        }

        $isValid = Validator::make(compact('from', 'to'), [
            'from' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
            'to' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
        ])->passes();

        $error = match (true) {
            ! $isValid => 'Enter both dates.',
            $to < $from => 'The last day cannot be before the first day.',
            CarbonImmutable::parse($from)->diffInDays($to) >= self::MAX_DAYS => 'Choose a period of up to three months.',
            default => null,
        };

        return $error === null ? [(string) $from, (string) $to, null] : [$start, $end, $error];
    }

    /**
     * @return array<string, mixed>
     */
    private function periodProps(Company $company, string $start, string $end, ?string $error): array
    {
        return [
            'period' => ['start' => $start, 'end' => $end, 'error' => $error],
            'cutoffs' => ReportPeriods::recent($company),
        ];
    }
}
