<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\BusinessType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Http\Requests\Attendance\ShiftScheduleRequest;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Attendance\ShiftPlan;
use App\Support\Attendance\ShiftPlanner;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Makes a schedule of several weeks in which people change shifts, and saves
 * it after the owner has looked at it.
 */
class ShiftShuffleController extends Controller
{
    use ListsEmployees;

    public function create(Request $request): Response
    {
        $company = $this->company($request);
        $today = PayPeriods::today();
        $shifts = $company->workShifts()->where('is_active', true)->orderBy('starts_at')->orderBy('name')->get();
        $isFoodService = $company->business_type === BusinessType::FoodService;

        return Inertia::render('attendance/shuffle-shifts', [
            'isReady' => ShiftAssignment::canHaveRestDays(),
            'employees' => ShiftPlan::candidates($company, $today->toDateString(), $today->addMonths(6)->toDateString())
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
                ->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'department_id'])
                ->map(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'name' => $employee->listName(),
                    'department_id' => $employee->department_id,
                ]),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'shifts' => $shifts->map(fn (WorkShift $shift) => $shift->only(['id', 'name', 'starts_at', 'ends_at', 'work_days'])),
            'maxPeople' => ShiftPlan::MAX_PEOPLE,
            'maxWeeks' => ShiftPlan::MAX_WEEKS,
            'today' => $today->toDateString(),
            'suggested' => [
                'shift_ids' => $this->suggestedShifts($shifts->all()),
                'starts_on' => $today->next(CarbonImmutable::MONDAY)->toDateString(),
                // Restaurants are open every day; the rest follows the shifts.
                'every_day' => $isFoodService,
            ],
        ]);
    }

    /**
     * Make a schedule, or check one that was changed by hand.
     */
    public function preview(ShiftScheduleRequest $request): JsonResponse
    {
        $plan = $request->plan();

        if ($request->has('rows')) {
            $grid = $request->grid($plan);
        } else {
            $needs = [];

            foreach ($plan->shifts->keys() as $id) {
                $needs[$id] = (int) ($request->validated('needs')[$id] ?? throw ValidationException::withMessages([
                    'needs' => __('Enter how many people each shift needs.'),
                ]));
            }

            $grid = $plan->propose(
                $request->validated('mode') === 'rotate',
                $needs,
                $request->integer('rest_days'),
                array_values(array_diff(range(1, 7), array_map(intval(...), $request->validated('open_days')))),
            );
        }

        return response()->json([
            'start' => $plan->start,
            'end' => $plan->end,
            'rows' => $plan->employees->only(array_keys($grid))->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'name' => $employee->listName(),
                'department' => $employee->department?->name,
                'cells' => $grid[$employee->id],
            ])->values(),
            'warnings' => $plan->warnings($grid),
        ]);
    }

    public function store(ShiftScheduleRequest $request): RedirectResponse
    {
        $company = $request->company();
        $people = 0;
        $plan = DB::transaction(function () use ($request, $company, &$people): ShiftPlan {
            // Payroll, attendance and other schedules wait for this one, so
            // everything is checked with what is true at the time of saving.
            Company::query()->whereKey($company->id)->lockForUpdate()->first();

            $plan = $request->plan();
            $plans = $plan->assignments($request->grid($plan));
            $people = count($plans);
            ShiftPlanner::replace($company, $plans, $plan->start, $plan->end);

            $only = $people === 1 ? $plan->employees->first() : null;
            $day = fn (string $date) => CarbonImmutable::parse($date)->format('j M Y');
            Audit::record(
                AuditModule::Attendance, AuditAction::Changed,
                'Saved a shift schedule for '.($only?->fullName() ?? Audit::count($people, 'employee'))
                    .", {$day($plan->start)} to {$day($plan->end)} ({$plan->shifts->pluck('name')->implode(', ')}).",
                $only,
            );

            return $plan;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Schedule saved for '.Audit::count($people, 'employee').'.']);

        return to_route('attendance.shifts.week.show', ['week' => $plan->start]);
    }

    /**
     * Start with the opening and closing shift when the company has them, or
     * else with its first two shifts.
     *
     * @param  array<int, WorkShift>  $shifts
     * @return list<int>
     */
    private function suggestedShifts(array $shifts): array
    {
        $isNamed = fn (WorkShift $shift, string $word) => str_starts_with((string) ($shift->getAttributes()['preset_key'] ?? ''), $word)
            || str_contains(mb_strtolower($shift->name), $word);
        $opening = array_find($shifts, fn (WorkShift $shift) => $isNamed($shift, 'opening'));
        $closing = array_find($shifts, fn (WorkShift $shift) => $isNamed($shift, 'closing'));

        return array_map(
            fn (WorkShift $shift) => $shift->id,
            $opening !== null && $closing !== null && $opening !== $closing ? [$opening, $closing] : array_slice(array_values($shifts), 0, 2),
        );
    }
}
