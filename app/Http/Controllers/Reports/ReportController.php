<?php

namespace App\Http\Controllers\Reports;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PayrollRun;
use App\Support\Attendance\ReportPeriods;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use App\Support\PrivateNumber;
use App\Support\Reports\ContributionReport;
use App\Support\Reports\EmployeeReport;
use App\Support\Reports\LeaveReport;
use App\Support\Reports\PayrollReport;
use App\Support\Reports\PeriodChoices;
use App\Support\Reports\Report;
use App\Support\Reports\ReportColumn;
use App\Support\Reports\ReportFile;
use App\Support\Reports\ReportQuery;
use App\Support\Reports\ReportView;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    use ListsRecords;

    /**
     * Reports by the name in the address. Attendance has its own pages.
     *
     * @var array<string, class-string<Report>>
     */
    public const array REPORTS = [
        'payroll' => PayrollReport::class,
        'contributions' => ContributionReport::class,
        'employees' => EmployeeReport::class,
        'leave' => LeaveReport::class,
    ];

    /**
     * Longest period of one report.
     */
    private const int MAX_DAYS = 366;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $today = PayPeriods::today();
        $latest = PayrollReport::approvedRuns($company)->first();

        return Inertia::render('reports/index', [
            'cutoff' => ReportPeriods::current($company),
            'payroll' => $latest === null ? null : ['id' => $latest->id, 'name' => PayrollReport::runName($latest), 'payday' => $latest->payday],
            'month' => [
                'start' => $today->startOfMonth()->toDateString(),
                'end' => $today->endOfMonth()->toDateString(),
            ],
        ]);
    }

    public function show(Request $request, string $report): Response
    {
        $company = $this->company($request);
        $source = $this->report($report);
        $view = $this->view($request, $source);
        [$query, $period] = $this->query($request, $company, $view);
        $table = $source->table($query);

        $sort = $table->column($this->filter($request, 'sort'))?->key;
        $direction = $this->filter($request, 'direction') === 'desc' ? 'desc' : 'asc';
        $table = $table->sorted($sort, $direction === 'desc');

        $total = count($table->rows);
        $page = min(max(1, $request->integer('page', 1)), max(1, (int) ceil($total / self::PER_PAGE)));
        $rows = $table->forScreen(array_slice($table->rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE));

        return Inertia::render('reports/show', [
            'report' => $report,
            'title' => $source->title(),
            'views' => array_map(fn (ReportView $item) => ['key' => $item->key, 'label' => $item->label], $source->views()),
            'view' => $view->key,
            'columns' => array_map(fn (ReportColumn $column) => $column->toArray(), $table->columns),
            'rows' => new LengthAwarePaginator($rows, $total, self::PER_PAGE, $page),
            'totals' => (object) array_intersect_key($table->forScreen([$table->totals()])[0], $table->totals()),
            'note' => $table->note,
            'hasRecords' => $table->hasRecords,
            'period' => $period,
            'shownFilters' => $view->filters,
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'leaveTypes' => in_array('leave_type', $view->filters, true) ? $company->leaveTypes()->orderBy('name')->get(['id', 'name']) : [],
            'runs' => in_array('run', $view->filters, true) ? $this->runs($query) : [],
            'statuses' => array_map(fn (EmployeeStatus $status) => ['value' => $status->value, 'label' => $status->label()], EmployeeStatus::cases()),
            'filters' => [
                'search' => $query->search,
                'department' => $query->department === null ? null : (string) $query->department,
                'status' => $query->status,
                'leave_type' => $query->leaveType === null ? null : (string) $query->leaveType,
                'run' => $query->run === null ? null : (string) $query->run,
                'sort' => $sort ?? '',
                'direction' => $direction,
            ],
        ]);
    }

    public function export(Request $request, string $report): BinaryFileResponse
    {
        $company = $this->company($request);
        $source = $this->report($report);
        $view = $this->view($request, $source);
        [$query, $period] = $this->query($request, $company, $view);
        $table = $source->table($query)->sorted($this->filter($request, 'sort'), $this->filter($request, 'direction') === 'desc');
        $format = $this->filter($request, 'format');
        $format = in_array($format, ReportFile::FORMATS, true) ? $format : 'xlsx';
        $dates = $period === null ? null : $this->periodLabel($query, $view);

        $file = ReportFile::download(
            $table,
            $format,
            $company->name,
            $source->title().', '.$view->inSentence(),
            array_values(array_filter([$dates, $this->filterLabel($query, $view, $company), $table->note])),
            implode('-', array_filter([$report, $view->key, match ($view->period) {
                'none' => now('Asia/Manila')->toDateString(),
                'year' => substr($query->start, 0, 4),
                'month' => substr($query->start, 0, 7),
                default => "{$query->start}-to-{$query->end}",
            }])),
            $request->boolean('numbers'),
        );

        $hasNumbers = $request->boolean('numbers') && array_filter($table->columns, fn (ReportColumn $column) => $column->type === 'private') !== [];
        Audit::record(AuditModule::Reports, AuditAction::Exported, sprintf(
            'Exported the %s report (%s%s) to %s%s.',
            mb_strtolower($source->title()), $view->inSentence(), $dates === null ? '' : ", {$dates}",
            ['pdf' => 'PDF', 'xlsx' => 'Excel', 'csv' => 'CSV'][$format],
            $hasNumbers ? ', including full government numbers' : '',
        ));

        return $file;
    }

    /**
     * Give the full government numbers of the rows on the page, when asked
     * for. They travel in the body, so that no address ever holds them.
     */
    public function numbers(Request $request): JsonResponse
    {
        $request->validate([
            'field' => ['required', 'string', Rule::in(ContributionReport::NUMBERS)],
            'employees' => ['required', 'array', 'max:'.self::PER_PAGE],
            'employees.*' => ['integer'],
        ]);

        $field = $request->string('field')->value();
        $numbers = [];

        foreach ($this->company($request)->employees()->withTrashed()->whereIn('id', $request->array('employees'))->get(['id', $field]) as $employee) {
            $number = $employee->getAttribute($field);
            $numbers[$employee->id] = PrivateNumber::format($field, is_string($number) ? $number : null);
        }

        $label = ['sss_number' => 'SSS', 'philhealth_number' => 'PhilHealth', 'pagibig_number' => 'Pag-IBIG', 'tin' => 'tax'][$field];
        Audit::record(
            AuditModule::Reports, AuditAction::Viewed,
            sprintf('Viewed the full %s numbers of %d %s in the government contributions report.', $label, count($numbers), count($numbers) === 1 ? 'employee' : 'employees'),
        );

        return response()->json((object) $numbers, headers: ['Cache-Control' => 'no-store, private']);
    }

    private function report(string $name): Report
    {
        return app(self::REPORTS[$name] ?? abort(404));
    }

    private function view(Request $request, Report $report): ReportView
    {
        $views = $report->views();
        $key = $this->filter($request, 'view');

        foreach ($views as $view) {
            if ($view->key === $key) {
                return $view;
            }
        }

        return $views[0];
    }

    /**
     * Read the period and filters from the address. Filters the view does not
     * show are ignored.
     *
     * @return array{ReportQuery, array{kind: string, start: string, end: string, error: string|null, choices: non-empty-list<array{start: string, end: string, label: string}>}|null}
     */
    private function query(Request $request, Company $company, ReportView $view): array
    {
        $value = fn (string $key) => in_array($key, $view->filters, true) ? $this->filter($request, $key) : null;
        $status = $value('status');
        $period = $this->period($request, $company, $view);
        $department = (int) $value('department');
        $leaveType = (int) $value('leave_type');

        $run = (int) $value('run');

        return [new ReportQuery(
            $company,
            $view->key,
            $period['start'] ?? now('Asia/Manila')->toDateString(),
            $period['end'] ?? now('Asia/Manila')->toDateString(),
            $value('search'),
            $department > 0 ? $department : null,
            // A view without this filter covers everyone.
            ! in_array('status', $view->filters, true) || $status === 'any' ? 'any' : (EmployeeStatus::tryFrom((string) $status)->value ?? 'current'),
            $leaveType > 0 ? $leaveType : null,
            $run > 0 ? $run : null,
        ), $period];
    }

    /**
     * @return array{kind: string, start: string, end: string, error: string|null, choices: non-empty-list<array{start: string, end: string, label: string}>}|null
     */
    private function period(Request $request, Company $company, ReportView $view): ?array
    {
        $choices = match ($view->period) {
            'range' => PeriodChoices::ranges($company),
            'year' => PeriodChoices::years($company),
            'month' => PeriodChoices::months(),
            default => null,
        };

        if ($choices === null) {
            return null;
        }

        $today = now('Asia/Manila')->toDateString();
        $period = ['kind' => $view->period, 'start' => $choices[0]['start'], 'end' => $choices[0]['end'], 'error' => null, 'choices' => $choices];

        // Open the newest month that has figures.
        if ($view->period === 'month' && ($month = ContributionReport::latestMonth($company)) !== null) {
            $day = CarbonImmutable::parse("{$month}-01");
            $period = [...$period, 'start' => $day->toDateString(), 'end' => $day->endOfMonth()->toDateString()];
        }

        // Leave can be planned ahead, so the newest year may still be to come.
        foreach ($view->period === 'year' ? $choices : [] as $choice) {
            if ($choice['start'] <= $today && $choice['end'] >= $today) {
                $period = [...$period, 'start' => $choice['start'], 'end' => $choice['end']];
            }
        }

        $from = $this->filter($request, 'from');
        $to = $this->filter($request, 'to');

        if ($from === null && $to === null) {
            return $period;
        }

        $isValid = Validator::make(compact('from', 'to'), [
            'from' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
            'to' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
        ])->passes();

        if ($isValid && $view->period !== 'range') {
            $day = CarbonImmutable::parse((string) $from);

            return [
                ...$period,
                'start' => ($view->period === 'year' ? $day->startOfYear() : $day->startOfMonth())->toDateString(),
                'end' => ($view->period === 'year' ? $day->endOfYear() : $day->endOfMonth())->toDateString(),
            ];
        }

        $error = match (true) {
            ! $isValid => 'Enter both dates.',
            $to < $from => 'The last day cannot be before the first day.',
            CarbonImmutable::parse($from)->diffInDays($to) >= self::MAX_DAYS => 'Choose a period of up to one year.',
            default => null,
        };

        return $error === null
            ? [...$period, 'start' => (string) $from, 'end' => (string) $to]
            : [...$period, 'error' => $error];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function runs(ReportQuery $query): array
    {
        return array_values(PayrollReport::approvedRuns($query->company, $query->start, $query->end)
            ->map(fn (PayrollRun $run) => ['id' => $run->id, 'name' => PayrollReport::runName($run)])->all());
    }

    private function periodLabel(ReportQuery $query, ReportView $view): string
    {
        $start = CarbonImmutable::parse($query->start);

        return match ($view->period) {
            'year' => $start->format('Y'),
            'month' => $start->format('F Y'),
            default => $start->format('j F Y').' to '.CarbonImmutable::parse($query->end)->format('j F Y'),
        };
    }

    /**
     * Name the filters, so that nobody takes part of a list for all of it.
     */
    private function filterLabel(ReportQuery $query, ReportView $view, Company $company): ?string
    {
        $labels = array_filter([
            $query->department === null ? null : 'Department: '.($company->departments()->find($query->department)->name ?? 'unknown'),
            in_array('status', $view->filters, true) ? 'Employees: '.match ($query->status) {
                'any' => 'everyone',
                'current' => 'current staff',
                default => mb_strtolower(EmployeeStatus::from($query->status)->label()),
            } : null,
            $query->leaveType === null ? null : 'Leave type: '.($company->leaveTypes()->find($query->leaveType)->name ?? 'unknown'),
            $query->run === null ? null : 'Payroll: '.(array_column($this->runs($query), 'name', 'id')[$query->run] ?? 'unknown'),
            $query->search === null ? null : "Search: {$query->search}",
        ]);

        return $labels === [] ? null : implode('. ', $labels).'.';
    }
}
