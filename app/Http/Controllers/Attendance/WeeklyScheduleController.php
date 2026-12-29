<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Models\Company;
use App\Models\Employee;
use App\Support\Attendance\DailySheet;
use App\Support\Attendance\DaySchedule;
use App\Support\Attendance\PlannedDays;
use App\Support\Attendance\ShiftPlan;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use App\Support\Pdf\PdfDocument;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * The saved schedule of a week, on screen and as a PDF to post at work.
 */
class WeeklyScheduleController extends Controller
{
    use ListsEmployees, ShowsToasts;

    private const int ROWS_PER_PAGE = 100;

    /** More would take too long to put in one file. */
    private const int MOST_IN_FILE = 300;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $monday = $this->monday($request);
        $department = $this->filter($request, 'department');
        $employees = $this->employees($company, $monday, $department);
        $days = $this->days($company, $employees, $monday);
        $pages = max(1, (int) ceil($employees->count() / self::ROWS_PER_PAGE));
        $page = min($pages, max(1, $request->integer('page', 1)));

        return Inertia::render('attendance/week', [
            'week' => $monday->toDateString(),
            'today' => PayPeriods::today()->toDateString(),
            'days' => ShiftPlan::dates($monday->toDateString(), $monday->addDays(6)->toDateString()),
            'holidays' => DailySheet::holidays($company, $monday->toDateString(), $monday->addDays(6)->toDateString())
                ->map(fn ($holiday) => $holiday->name),
            'rows' => $employees->forPage($page, self::ROWS_PER_PAGE)->values()->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->listName(),
                'position' => $employee->position?->title,
                'cells' => array_map(fn (?DaySchedule $day) => $day?->toArray(), array_values($days[$employee->id])),
            ]),
            'shifts' => array_map(
                fn (array $shift) => [...$shift, 'counts' => array_values($shift['counts'])],
                PlannedDays::perShift($days),
            ),
            'total' => $employees->count(),
            'page' => $page,
            'pages' => $pages,
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'department' => $department,
        ]);
    }

    public function download(Request $request): FileResponse
    {
        $company = $this->company($request);
        $monday = $this->monday($request);
        $department = $this->filter($request, 'department');
        $employees = $this->employees($company, $monday, $department);

        if ($employees->count() > self::MOST_IN_FILE) {
            return $this->backWithToast('A file can have up to '.self::MOST_IN_FILE.' employees. Choose a department first.', 'error');
        }

        $sunday = $monday->addDays(6);
        $period = $monday->format('j M').' to '.$sunday->format('j M Y');
        $departmentName = $department === null ? null : $company->departments()->whereKey((int) $department)->value('name');
        $file = PdfDocument::download('pdf.shift-schedule', [
            'company' => $company->trade_name ?: $company->name,
            'department' => $departmentName,
            'period' => $period,
            'dates' => ShiftPlan::dates($monday->toDateString(), $sunday->toDateString()),
            'holidays' => DailySheet::holidays($company, $monday->toDateString(), $sunday->toDateString()),
            'employees' => $employees,
            'days' => $this->days($company, $employees, $monday),
        ], "shift-schedule-{$monday->toDateString()}.pdf", landscape: true);

        Audit::record(AuditModule::Attendance, AuditAction::Exported, "Downloaded the shift schedule for {$period}.");

        return $file;
    }

    /**
     * @return Collection<int, Employee>
     */
    private function employees(Company $company, CarbonImmutable $monday, ?string $department): Collection
    {
        return DailySheet::employedDuring($company, $monday->toDateString(), $monday->addDays(6)->toDateString())
            ->when($department !== null, fn ($query) => $query->where('department_id', (int) $department))
            ->with('position:id,title')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'company_id', 'position_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'status', 'date_hired', 'end_date'])
            ->toBase();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, DaySchedule|null>>
     */
    private function days(Company $company, Collection $employees, CarbonImmutable $monday): array
    {
        $days = [];

        foreach ($employees->chunk(500) as $chunk) {
            $days += PlannedDays::for($company, $chunk, $monday->toDateString(), $monday->addDays(6)->toDateString());
        }

        return $days;
    }

    /**
     * Any day of the week will do. Without a valid one, it is this week.
     */
    private function monday(Request $request): CarbonImmutable
    {
        $week = $this->filter($request, 'week');
        $isDate = $week !== null && preg_match('/^20\d\d-\d\d-\d\d$/', $week) === 1 && checkdate((int) substr($week, 5, 2), (int) substr($week, 8, 2), (int) substr($week, 0, 4));

        return ($isDate ? CarbonImmutable::parse($week) : PayPeriods::today())->startOfWeek(CarbonImmutable::MONDAY);
    }
}
