<?php

namespace App\Support\Attendance;

use App\Enums\PayrollRunType;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Audit\Audit;
use App\Support\Payroll\ApprovedPayroll;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * A schedule that is being made: the shift or rest day of each person on each
 * day, before it is saved. It runs from any day to a Sunday.
 */
final readonly class ShiftPlan
{
    public const int MAX_PEOPLE = 100;

    public const int MAX_WEEKS = 8;

    /** Hours between two shifts below which there is a warning. */
    public const int HOURS_APART = 11;

    /** Labor Code, Article 91: a rest day after six workdays in a row. */
    private const int DAYS_IN_A_ROW = 6;

    /** Days before and after the period that are checked with it. */
    private const int AROUND = 7;

    /** @var list<string> */
    public array $dates;

    public string $end;

    /**
     * @param  Collection<int, Employee>  $employees  By ID
     * @param  Collection<int, WorkShift>  $shifts  By ID, in the order of the rotation
     */
    public function __construct(
        private Company $company,
        public Collection $employees,
        public Collection $shifts,
        public string $start,
        int $weeks,
    ) {
        $this->end = self::endOf($start, $weeks);
        $this->dates = self::dates($start, $this->end);
    }

    /**
     * Get the Sunday on which the period ends. A first week that starts after
     * Monday counts as a week.
     */
    public static function endOf(string $start, int $weeks): string
    {
        return CarbonImmutable::parse($start)->startOfWeek(CarbonImmutable::MONDAY)->addDays($weeks * 7 - 1)->toDateString();
    }

    /**
     * @return list<string>
     */
    public static function dates(string $start, string $end): array
    {
        $dates = [];

        for ($day = CarbonImmutable::parse($start); $day->toDateString() <= $end; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }

    /**
     * Keep the people who can be scheduled in a period.
     *
     * @return Builder<Employee>
     */
    public static function candidates(Company $company, string $start, string $end): Builder
    {
        return DailySheet::employedDuring($company, $start, $end)->getQuery();
    }

    /**
     * Get the regular payroll that closed a day, if any.
     */
    public static function approvedPayroll(Company $company, string $start, string $end): ?PayrollRun
    {
        return Schema::hasTable('payroll_runs')
            ? ApprovedPayroll::runs($company)
                ->where('type', PayrollRunType::Regular)
                ->where('period_start', '<=', $end)
                ->where('period_end', '>=', $start)
                ->orderBy('period_start')
                ->first()
            : null;
    }

    public function isEmployedOn(Employee $employee, string $date): bool
    {
        return $date >= $employee->date_hired->toDateString()
            && ($employee->end_date === null || $date <= $employee->end_date->toDateString()
                // An old end date of someone who works here again says nothing.
                || (! $employee->status->hasLeft() && $employee->end_date->toDateString() < $this->start));
    }

    /**
     * @param  array<int, int>  $needs  By shift ID
     * @param  list<int>  $closedDays
     * @return array<int, list<int|null>>
     */
    public function propose(bool $rotate, array $needs, int $restDays, array $closedDays): array
    {
        $people = [];

        foreach ($this->employees as $id => $employee) {
            $days = array_keys(array_filter($this->dates, fn (string $date) => $this->isEmployedOn($employee, $date)));

            if ($days !== []) {
                $people[$id] = [$days[0], $days[count($days) - 1]];
            }
        }

        $from = CarbonImmutable::parse($this->start)->subDays(self::DAYS_IN_A_ROW)->toDateString();
        $planned = ShiftPlanner::during($this->company, array_keys($people), $from, $this->start);
        $before = array_reverse(array_slice(self::dates($from, $this->start), 0, -1));
        $workedBefore = [];

        foreach (array_keys($people) as $id) {
            $free = array_find_key($before, fn (string $date) => $this->shiftOn($this->employees[$id], $date, [], $planned->get($id)) === null);
            $workedBefore[$id] = $free ?? count($before);
        }

        $tooClose = [];

        foreach ($this->shifts as $from => $shift) {
            foreach ($this->shifts as $to => $next) {
                $tooClose[$from][$to] = self::minutesBetween($shift, $next) < self::HOURS_APART * 60;
            }
        }

        return new ShiftShuffler(
            $people,
            array_map(fn (string $date) => CarbonImmutable::parse($date)->dayOfWeekIso, $this->dates),
            array_values($this->shifts->keys()->all()),
            $needs,
            $tooClose,
            $workedBefore,
        )->make($rotate, $restDays, $closedDays);
    }

    /**
     * Read a schedule that was sent in. Null when it does not fit: a shift
     * that was not chosen, or a day too many or too few. That also happens
     * when someone's first or last day was changed in the meantime.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array<int, list<int|null>>|null
     */
    public function read(array $rows): ?array
    {
        $grid = [];

        foreach ($rows as $id => $cells) {
            $employee = $this->employees->get($id);

            if ($employee === null || ! array_is_list($cells) || count($cells) !== count($this->dates)) {
                return null;
            }

            foreach ($this->dates as $day => $date) {
                $cell = $cells[$day];
                $isValid = $this->isEmployedOn($employee, $date)
                    ? is_int($cell) && ($cell === ShiftShuffler::REST || $this->shifts->has($cell))
                    : $cell === null;

                if (! $isValid) {
                    return null;
                }

                $grid[$id][] = $cell;
            }
        }

        return $grid;
    }

    /**
     * Turn the days into assignments, as few as possible: days with the same
     * shift go together as long as each weekday is always worked or always off.
     *
     * @param  array<int, list<int|null>>  $grid
     * @return array<int, list<array{work_shift_id: int, rest_days: list<int>, starts_on: string, ends_on: string}>>
     */
    public function assignments(array $grid): array
    {
        $plans = [];

        foreach ($grid as $id => $cells) {
            $parts = [];
            $part = null;

            foreach ($cells as $day => $cell) {
                if ($cell === null) {
                    continue;
                }

                $weekday = CarbonImmutable::parse($this->dates[$day])->dayOfWeekIso;
                $isRest = $cell === ShiftShuffler::REST;
                $fits = $part !== null
                    && ($part['week'][$weekday] ?? $isRest) === $isRest
                    && ($isRest || $part['shift'] === null || $part['shift'] === $cell);

                if (! $fits) {
                    if ($part !== null) {
                        $parts[] = $part;
                    }

                    $part = ['shift' => null, 'week' => [], 'start' => $this->dates[$day], 'end' => ''];
                }

                $part['week'][$weekday] = $isRest;
                $part['end'] = $this->dates[$day];
                $part['shift'] ??= $isRest ? null : $cell;
            }

            if ($part !== null) {
                $parts[] = $part;
            }

            // Rest days on their own belong to the shift next to them, which
            // counts when the person works on such a day after all.
            $known = array_values(array_filter(array_column($parts, 'shift')));
            $shift = $known[0] ?? $this->shifts->firstOrFail()->id;
            $plans[$id] = [];

            foreach ($parts as $part) {
                $shift = $part['shift'] ?? $shift;
                $plans[$id][] = [
                    'work_shift_id' => $shift,
                    'rest_days' => array_values(array_filter(range(1, 7), fn (int $weekday) => $part['week'][$weekday] ?? false)),
                    'starts_on' => $part['start'],
                    'ends_on' => $part['end'],
                ];
            }
        }

        return $plans;
    }

    /**
     * Get what the owner should know before saving. None of it stops them.
     *
     * @param  array<int, list<int|null>>  $grid
     * @return list<array{type: string, title: string, items: list<array{employee_id: int|null, date: string|null, text: string}>}>
     */
    public function warnings(array $grid): array
    {
        $ids = array_keys($grid);
        $day = fn (string $date) => CarbonImmutable::parse($date)->format('j M');
        $from = CarbonImmutable::parse($this->start)->subDays(self::AROUND)->toDateString();
        $to = CarbonImmutable::parse($this->end)->addDays(self::AROUND)->toDateString();
        $dates = self::dates($from, $to);
        $planned = ShiftPlanner::during($this->company, $ids, $from, $to);
        $leave = ApprovedLeave::during($this->company, $ids, $this->start, $this->end);
        $close = $long = $away = $unplanned = [];

        foreach ($grid as $id => $cells) {
            $employee = $this->employees[$id];
            $name = $employee->listName();
            $own = array_combine($this->dates, $cells);
            $previous = null;
            $run = [];
            $leaveDates = [];

            foreach ([...$dates, null] as $date) {
                $shift = $date === null ? null : $this->shiftOn($employee, $date, $own, $planned->get($id));

                if ($date !== null && $shift !== null && $previous !== null
                    && ($minutes = self::minutesBetween($previous, $shift)) < self::HOURS_APART * 60
                    && $date >= $this->start && CarbonImmutable::parse($date)->subDay()->toDateString() <= $this->end) {
                    $close[] = [
                        'employee_id' => $id,
                        'date' => $date > $this->end ? $this->end : $date,
                        'text' => $minutes < 0
                            ? "{$name} starts on {$day($date)} before the shift of the day before has ended."
                            : "{$name} has ".self::hours($minutes)." between shifts before {$day($date)}.",
                    ];
                }

                if ($shift !== null) {
                    $run[] = $date;
                } else {
                    if (count($run) > self::DAYS_IN_A_ROW && $run[0] <= $this->end && end($run) >= $this->start) {
                        $long[] = [
                            'employee_id' => $id,
                            'date' => max($this->start, min($this->end, $run[self::DAYS_IN_A_ROW])),
                            'text' => "{$name} works ".count($run)." days in a row, {$day($run[0])} to {$day(end($run))}.",
                        ];
                    }

                    $run = [];
                }

                $previous = $shift;

                if ($shift !== null && $leave->name($id, $date) !== null) {
                    $leaveDates[$leave->name($id, $date)][] = $date;
                }
            }

            foreach ($leaveDates as $leaveName => $list) {
                $away[] = [
                    'employee_id' => $id,
                    'date' => $list[0],
                    'text' => "{$name}: {$leaveName}, ".implode(', ', array_map($day, $list)).'.',
                ];
            }

            $after = CarbonImmutable::parse($this->end)->addDay()->toDateString();

            if ($this->isEmployedOn($employee, $after) && ShiftPlanner::on($planned->get($id), $after) === null) {
                $unplanned[] = $name;
            }
        }

        $warnings = [];

        foreach ([
            ['close', 'Less than '.self::HOURS_APART.' hours between shifts', $close],
            ['long', 'More than six days in a row without a rest day, which the Labor Code requires', $long],
            ['leave', 'On approved leave, but scheduled to work', $away],
            ['notes', 'Good to know', $this->notes($ids, $unplanned)],
        ] as [$type, $title, $items]) {
            if ($items !== []) {
                $warnings[] = ['type' => $type, 'title' => $title, 'items' => $items];
            }
        }

        return $warnings;
    }

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $unplanned  People without a shift after the period
     * @return list<array{employee_id: null, date: null, text: string}>
     */
    private function notes(array $ids, array $unplanned): array
    {
        $notes = [];
        $day = fn (string $date) => CarbonImmutable::parse($date)->format('j M Y');
        $recorded = AttendanceRecord::query()
            ->where('company_id', $this->company->id)
            ->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$this->start, $this->end])
            ->distinct()->orderBy('work_date')->pluck('work_date');

        if ($recorded->isNotEmpty()) {
            $dates = $recorded->map(fn (string $date) => CarbonImmutable::parse($date)->format('j M'));
            $notes[] = 'Attendance is already recorded on '.$dates->take(5)->implode(', ')
                .($dates->count() > 5 ? ' and '.Audit::count($dates->count() - 5, 'more day') : '')
                .'. Those records keep their schedule until you save them again.';
        }

        $run = self::approvedPayroll($this->company, $this->start, $this->end);

        if ($run !== null) {
            $notes[] = "Payroll for {$day($run->period_start)} to {$day($run->period_end)} is already approved. It will not change.";
        }

        if ($unplanned !== []) {
            $notes[] = Audit::count(count($unplanned), 'employee').(count($unplanned) === 1 ? ' has' : ' have')
                ." no shift after {$day($this->end)}. Make the next schedule before then.";
        }

        return array_map(fn (string $text) => ['employee_id' => null, 'date' => null, 'text' => $text], $notes);
    }

    /**
     * Get the shift that someone works on a day, or null when they are off.
     * Around the period, that is what was planned before.
     *
     * @param  array<string, int|null>  $own
     * @param  Collection<int, ShiftAssignment>|null  $planned
     */
    private function shiftOn(Employee $employee, string $date, array $own, ?Collection $planned): ?WorkShift
    {
        if (array_key_exists($date, $own)) {
            return $own[$date] === null || $own[$date] === ShiftShuffler::REST ? null : $this->shifts[$own[$date]];
        }

        $shift = $this->isEmployedOn($employee, $date) ? ShiftPlanner::on($planned, $date) : null;

        return $shift !== null && in_array(CarbonImmutable::parse($date)->dayOfWeekIso, $shift->work_days, true) ? $shift : null;
    }

    /**
     * Minutes from the end of a shift to the start of one on the next day.
     */
    private static function minutesBetween(WorkShift $shift, WorkShift $next): int
    {
        [$from, $to] = array_map(AttendanceCalculator::minutes(...), [$shift->starts_at, $next->starts_at]);

        return $to + 24 * 60 - $from - WorkShift::lengthInMinutes($shift->starts_at, $shift->ends_at);
    }

    private static function hours(int $minutes): string
    {
        $rest = $minutes % 60;

        return Audit::count(intdiv($minutes, 60), 'hour').($rest === 0 ? '' : " {$rest} min");
    }
}
