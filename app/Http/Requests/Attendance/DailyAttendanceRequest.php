<?php

namespace App\Http\Requests\Attendance;

use App\Enums\AttendanceStatus;
use App\Http\Requests\Company\CompanyRequest;
use App\Support\Attendance\AttendanceCalculator;
use App\Support\Attendance\DailySheet;
use App\Support\Attendance\DaySchedule;
use App\Support\PayPeriods;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Rows of the daily sheet, keyed by employee ID. A row without a status
 * removes what was recorded.
 */
class DailyAttendanceRequest extends CompanyRequest
{
    /**
     * A longer day is a typing mistake, such as 05:00 for 5:00 PM.
     */
    private const int LONGEST_DAY = 20 * 60;

    private ?DailySheet $sheet = null;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $time = ['nullable', 'string', 'date_format:H:i'];

        return [
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.PayPeriods::today()->toDateString()],
            'rows' => ['required', 'array', 'max:2000'],
            'rows.*' => ['array'],
            'rows.*.status' => ['nullable', Rule::enum(AttendanceStatus::class)],
            'rows.*.time_in' => $time,
            'rows.*.break_out' => $time,
            'rows.*.break_in' => $time,
            'rows.*.time_out' => $time,
            'rows.*.remarks' => ['nullable', 'string', 'max:255'],
            'rows.*.use_new_schedule' => ['boolean'],
        ];
    }

    /**
     * Check each day as a whole, once the values themselves are valid.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $sheet = $this->sheet();
            $now = DailySheet::minutesNow($sheet->date);

            foreach ($this->input('rows') as $id => $row) {
                if (! $sheet->employees->has($id)) {
                    $validator->errors()->add("rows.{$id}.status", __('This person did not work here on that date.'));
                } elseif (($row['status'] ?? null) === AttendanceStatus::Present->value) {
                    foreach ($this->timeErrors($this->schedule((int) $id, $row), $row, $now) as $field => $message) {
                        $validator->errors()->add("rows.{$id}.{$field}", $message);
                    }
                }
            }
        }];
    }

    public function sheet(): DailySheet
    {
        return $this->sheet ??= DailySheet::for($this->company(), $this->string('date')->toString());
    }

    /**
     * Recorded days keep their schedule, unless the user asks for the new one.
     *
     * @param  array<string, mixed>  $row
     */
    public function schedule(int $employeeId, array $row): DaySchedule
    {
        $record = $this->sheet()->records->get($employeeId);

        return $record === null || ($row['use_new_schedule'] ?? false)
            ? $this->sheet()->plan($employeeId)
            : DaySchedule::recorded($record);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function timeErrors(DaySchedule $schedule, array $row, int $now): array
    {
        $in = $row['time_in'] ?? null;
        $out = $row['time_out'] ?? null;
        $breakOut = $row['break_out'] ?? null;
        $breakIn = $row['break_in'] ?? null;

        if ($in === null && $out === null) {
            return ['time_in' => __('Enter the time in, or choose another status.')];
        }

        if (($breakOut === null) !== ($breakIn === null)) {
            return [$breakOut === null ? 'break_out' : 'break_in' => __('Enter both the start and the end of the break.')];
        }

        if ($breakOut !== null && ($in === null || $out === null)) {
            return [$in === null ? 'time_in' : 'time_out' => __('A break needs a time in and a time out.')];
        }

        [$start, , , $end] = AttendanceCalculator::place($schedule, $in, $breakOut, $breakIn, $out);

        if ($start !== null && $end !== null && $end - $start > self::LONGEST_DAY) {
            return ['time_out' => __('These times add up to more than 20 hours. Check the order and AM or PM.')];
        }

        return match (true) {
            $start !== null && $start > $now => ['time_in' => __('This time has not come yet.')],
            $end !== null && $end > $now => ['time_out' => __('This time has not come yet. Leave it empty for now.')],
            default => [],
        };
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.before_or_equal' => __('Attendance cannot be recorded for a future date.'),
            'rows.required' => __('There is nothing to save.'),
            'rows.max' => __('Save at most 2,000 employees at a time.'),
            'rows.*.*.date_format' => __('Enter a time, such as 08:00.'),
            'rows.*.remarks.max' => __('Remarks can have up to 255 characters.'),
        ];
    }
}
