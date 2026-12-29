<?php

namespace App\Http\Requests\Payroll;

use App\Enums\PayrollRunType;
use App\Http\Requests\Company\CompanyRequest;
use App\Support\PayPeriods;
use App\Support\Payroll\PayCalendar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Period from PayCalendar
 */
class PayrollRunRequest extends CompanyRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PayrollRunType::class)],
            // The first day of a cut-off of the schedule.
            'period' => ['required_if:type,regular', 'nullable', 'date_format:Y-m-d'],
            'payday' => ['required', 'date_format:Y-m-d', 'after:2025-01-01', 'before:'.PayPeriods::today()->addYear()->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['period.required_if' => 'Choose a cut-off period.'];
    }

    public function type(): PayrollRunType
    {
        return PayrollRunType::from((string) $this->validated('type'));
    }

    /**
     * Get the chosen period from the schedule, never from the request.
     *
     * @return Period
     */
    public function period(): array
    {
        $payday = (string) $this->validated('payday');

        if ($this->type() === PayrollRunType::ThirteenthMonth) {
            $year = substr($payday, 0, 4);

            return ['start' => "{$year}-01-01", 'end' => "{$year}-12-31", 'payday' => $payday, 'month' => "{$year}-12", 'position' => 1, 'periods' => 1];
        }

        $start = $this->validated('period');

        return array_find(PayCalendar::recent($this->company()), fn (array $period) => $period['start'] === $start)
            ?? throw ValidationException::withMessages(['period' => 'This period is not in your payroll schedule.']);
    }
}
