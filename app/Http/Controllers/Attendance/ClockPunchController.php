<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Models\ClockPunch;
use App\Models\Company;
use App\Models\Employee;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use App\Support\TimeClock\TimeClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every time in and time out from the portal, for the owner.
 */
class ClockPunchController extends Controller
{
    use ListsEmployees, ShowsToasts;

    private const int ROWS = 25;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $isReady = TimeClock::isReady();
        [$start, $end, $error] = $this->period($request);
        $employee = $this->filter($request, 'employee');
        $show = $this->filter($request, 'show');
        $filters = [
            'search' => $this->filter($request, 'search'),
            'employee' => ctype_digit((string) $employee) ? $employee : null,
            'show' => in_array($show, ['flagged', 'review'], true) ? $show : null,
        ];

        $punches = $isReady
            ? $this->punches($company, $filters, $start, $end)->with(['employee', 'reviewer:id,name'])
                ->orderByDesc('punched_at')->orderByDesc('id')->paginate(self::ROWS)->withQueryString()
            : new LengthAwarePaginator([], 0, self::ROWS);

        return Inertia::render('attendance/time-clock', [
            'isReady' => $isReady,
            'isOn' => TimeClock::active($company) !== null,
            'punches' => $punches->through($this->row(...)),
            'period' => ['start' => $start, 'end' => $end, 'error' => $error],
            'periods' => self::periods(),
            'employees' => $isReady
                ? $company->employees()->withTrashed()->whereIn('id', $company->hasMany(ClockPunch::class)->select('employee_id'))
                    ->orderBy('last_name')->orderBy('first_name')->get()
                    ->map(fn (Employee $employee) => ['value' => (string) $employee->id, 'label' => $employee->listName()])
                : [],
            'filters' => [...$filters, 'sort' => 'punched_at', 'direction' => 'desc'],
        ]);
    }

    /**
     * Mark a punch as reviewed, or take that back.
     */
    public function review(Request $request, int $punch): RedirectResponse
    {
        abort_unless(TimeClock::isReady(), 404);
        $request->validate(['reviewed' => ['required', 'boolean']]);
        $isReviewed = $request->boolean('reviewed');

        DB::transaction(function () use ($request, $punch, $isReviewed): void {
            // Punches of other companies are not found.
            $punch = $this->company($request)->hasMany(ClockPunch::class)->lockForUpdate()->findOrFail($punch);

            if (($punch->reviewed_at !== null) === $isReviewed) {
                return;
            }

            $punch->forceFill([
                'reviewed_at' => $isReviewed ? now() : null,
                'reviewed_by' => $isReviewed ? $request->user()->id : null,
            ])->save();
            $employee = $punch->employee;
            Audit::record(
                AuditModule::Attendance, AuditAction::Changed,
                ($isReviewed ? 'Reviewed' : 'Took back the review of').' the '.mb_strtolower($punch->action->label())
                    ." of {$employee->fullName()} on ".$punch->localTime()->format('j M Y, g:i A').'.',
                $employee,
            );
        });

        return $this->backWithToast($isReviewed ? __('Marked as reviewed.') : __('Set back to not reviewed.'));
    }

    /**
     * @param  array{search: string|null, employee: string|null, show: string|null}  $filters
     * @return HasMany<ClockPunch, Company>
     */
    private function punches(Company $company, array $filters, string $start, string $end): HasMany
    {
        $punches = $company->hasMany(ClockPunch::class)
            // Days in Manila; the times are stored in UTC.
            ->where('punched_at', '>=', CarbonImmutable::parse($start, PayPeriods::TIMEZONE)->utc())
            ->where('punched_at', '<', CarbonImmutable::parse($end, PayPeriods::TIMEZONE)->addDay()->utc())
            ->when($filters['employee'] !== null, fn ($query) => $query->where('employee_id', (int) $filters['employee']))
            ->when($filters['show'] !== null, fn ($query) => $query->where('is_flagged', true))
            ->when($filters['show'] === 'review', fn ($query) => $query->whereNull('reviewed_at'));

        if ($filters['search'] !== null) {
            $punches->whereIn('employee_id', $this->filteredEmployees($company, [
                'search' => $filters['search'], 'department' => null, 'position' => null, 'employment' => null, 'status' => 'any',
            ])->withTrashed()->select('id'));
        }

        return $punches;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ClockPunch $punch): array
    {
        return [
            'id' => $punch->id,
            // Deleted employees have no page to open.
            'employee_id' => $punch->employee->trashed() ? null : $punch->employee->id,
            'name' => $punch->employee->listName(),
            'employee_number' => $punch->employee->trashed() ? null : $punch->employee->employee_number,
            'action' => $punch->action->value,
            'action_label' => $punch->action->label(),
            'date' => $punch->localTime()->toDateString(),
            'time' => $punch->localTime()->format('H:i'),
            'work_date' => $punch->work_date,
            'place' => $punch->place->label(),
            'is_inside' => $punch->place->isInside(),
            'site' => $punch->site_name,
            'distance_m' => $punch->distance_m,
            'accuracy_m' => $punch->accuracy_m,
            'latitude' => $punch->latitude,
            'longitude' => $punch->longitude,
            'ip_address' => $punch->ip_address,
            'note' => $punch->note?->label(),
            'is_flagged' => $punch->is_flagged,
            'reviewed' => $punch->reviewed_at === null ? null : [
                'on' => $punch->reviewed_at->timezone(PayPeriods::TIMEZONE)->toDateString(),
                'by' => $punch->reviewer?->name,
            ],
        ];
    }

    /**
     * Read the period from the address, or use the last 7 days.
     *
     * @return array{string, string, string|null} Start, end, and why the asked period was not used
     */
    private function period(Request $request): array
    {
        ['start' => $start, 'end' => $end] = self::periods()[1];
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
            CarbonImmutable::parse($from)->diffInDays($to) > 366 => 'Choose a period of up to one year.',
            default => null,
        };

        return $error === null ? [(string) $from, (string) $to, null] : [$start, $end, $error];
    }

    /**
     * @return array{array{start: string, end: string, label: string}, array{start: string, end: string, label: string}, array{start: string, end: string, label: string}}
     */
    private static function periods(): array
    {
        $today = PayPeriods::today();
        $last = fn (int $days) => [
            'start' => $today->subDays($days - 1)->toDateString(),
            'end' => $today->toDateString(),
            'label' => $days === 1 ? 'Today' : "Last {$days} days",
        ];

        return [$last(1), $last(7), $last(30)];
    }
}
