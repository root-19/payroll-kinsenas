<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Company\CompanyRequest;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\WorkShift;
use App\Support\Attendance\ShiftPlan;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The choices for a schedule and, once there is one, its days. Used for making
 * a schedule, checking a changed one and saving it.
 */
class ShiftScheduleRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = PayPeriods::today();
        $isSaving = $this->routeIs('attendance.shifts.shuffle.store');

        return [
            'shift_ids' => ['bail', 'required', 'array', 'list', 'min:2', 'max:6'],
            'shift_ids.*' => ['bail', 'required', 'integer', 'distinct', $this->activeInCompany('work_shifts')],
            'starts_on' => [
                'bail', 'required', 'date_format:Y-m-d',
                'after_or_equal:'.$today->subMonth()->toDateString(), 'before_or_equal:'.$today->addMonths(6)->toDateString(),
            ],
            'weeks' => ['bail', 'required', 'integer', 'between:1,'.ShiftPlan::MAX_WEEKS],

            // To make one.
            'employee_ids' => ['bail', 'exclude_with:rows', 'required', 'array', 'list', 'max:'.ShiftPlan::MAX_PEOPLE],
            'employee_ids.*' => ['bail', 'integer', 'distinct'],
            'mode' => ['bail', 'exclude_with:rows', 'required', Rule::in(['rotate', 'shuffle'])],
            'needs' => ['bail', 'exclude_with:rows', 'required', 'array'],
            'needs.*' => ['bail', 'required', 'integer', 'between:1,'.ShiftPlan::MAX_PEOPLE],
            'rest_days' => ['bail', 'exclude_with:rows', 'required', 'integer', 'between:1,2'],
            'open_days' => ['bail', 'exclude_with:rows', 'required', 'array', 'list'],
            'open_days.*' => ['bail', 'integer', 'distinct', 'between:1,7'],

            // To check or save one. The days are read by ShiftPlan::read().
            'rows' => ['bail', $isSaving ? 'required' : 'sometimes', 'array', 'list', 'min:1', 'max:'.ShiftPlan::MAX_PEOPLE],
            'rows.*.id' => ['bail', 'required', 'integer', 'distinct'],
            'rows.*.cells' => ['bail', 'required', 'array', 'list', 'max:'.(ShiftPlan::MAX_WEEKS * 7)],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_ids.required' => __('Choose at least one employee.'),
            'employee_ids.max' => __('A schedule can have up to :max employees. Choose one department at a time.'),
            'shift_ids.required' => __('Choose at least two shifts.'),
            'shift_ids.min' => __('Choose at least two shifts.'),
            'shift_ids.max' => __('Choose up to :max shifts.'),
            'shift_ids.*.exists' => __('Choose active shifts.'),
            'starts_on.required' => __('Enter the first day.'),
            'starts_on.after_or_equal' => __('The first day can be up to a month ago.'),
            'starts_on.before_or_equal' => __('The first day can be up to six months ahead.'),
            'weeks.*' => __('Choose 1 to :count weeks.', ['count' => ShiftPlan::MAX_WEEKS]),
            'needs.*.*' => __('Enter how many people each shift needs, from 1 to :count.', ['count' => ShiftPlan::MAX_PEOPLE]),
            'open_days.required' => __('Choose at least one day.'),
            'rows.*' => __('Make a schedule first.'),
        ];
    }

    /**
     * Get the period with its people and shifts, all of the user's company.
     *
     * @throws ValidationException
     */
    public function plan(): ShiftPlan
    {
        if (! ShiftAssignment::canHaveRestDays()) {
            throw ValidationException::withMessages(['schedule' => __('Run the latest database migration first.')]);
        }

        $company = $this->company();
        $start = (string) $this->validated('starts_on');
        $weeks = (int) $this->validated('weeks');
        $end = ShiftPlan::endOf($start, $weeks);
        $ids = array_map(intval(...), $this->has('rows')
            ? array_column($this->validated('rows'), 'id')
            : $this->validated('employee_ids'));

        /** @var Collection<int, Employee> $employees */
        $employees = ShiftPlan::candidates($company, $start, $end)->whereKey($ids)
            ->with('department:id,name')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get()->keyBy('id')->toBase();

        if ($employees->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'employee_ids' => __('Some of these employees do not work for you in this period. Reload the page and choose again.'),
            ]);
        }

        $this->refuseApprovedPayroll();

        $shiftIds = array_map(intval(...), $this->validated('shift_ids'));
        /** @var Collection<int, WorkShift> $shifts */
        $shifts = $company->workShifts()->whereKey($shiftIds)->get()
            ->sortBy(fn (WorkShift $shift) => array_search($shift->id, $shiftIds, true))->keyBy('id')->toBase();

        return new ShiftPlan($company, $employees, $shifts, $start, $weeks);
    }

    /**
     * A schedule cannot start on a day that has been paid.
     *
     * @throws ValidationException
     */
    public function refuseApprovedPayroll(): void
    {
        $start = (string) $this->validated('starts_on');
        $run = ShiftPlan::approvedPayroll($this->company(), $start, $start);

        if ($run !== null) {
            $day = fn (string $date) => CarbonImmutable::parse($date)->format('j M Y');

            throw ValidationException::withMessages([
                'starts_on' => "Payroll for {$day($run->period_start)} to {$day($run->period_end)} is already approved. Start after it.",
            ]);
        }
    }

    /**
     * @return array<int, list<int|null>>
     *
     * @throws ValidationException
     */
    public function grid(ShiftPlan $plan): array
    {
        return $plan->read(array_column($this->validated('rows'), 'cells', 'id'))
            ?? throw ValidationException::withMessages([
                'schedule' => __('The employees or shifts were changed while you were working on this. Make the schedule again.'),
            ]);
    }
}
