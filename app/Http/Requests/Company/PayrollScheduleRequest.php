<?php

namespace App\Http\Requests\Company;

use App\Enums\PayFrequency;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class PayrollScheduleRequest extends CompanyRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Fields of the other frequencies are dropped, not saved.
        $monthly = $this->isFrequency(PayFrequency::SemiMonthly, PayFrequency::Monthly) ? 'required' : 'exclude';
        $semiMonthly = $this->isFrequency(PayFrequency::SemiMonthly) ? 'required' : 'exclude';
        $weekly = $this->isFrequency(PayFrequency::Weekly) ? 'required' : 'exclude';

        return [
            'frequency' => ['required', Rule::enum(PayFrequency::class)],
            'first_cutoff_day' => [$monthly, 'integer', 'min:1', $this->isFrequency(PayFrequency::SemiMonthly) ? 'max:27' : 'max:31'],
            'first_pay_day' => [$monthly, 'integer', 'between:1,31'],
            'second_cutoff_day' => [$semiMonthly, 'integer', 'max:31', 'gt:first_cutoff_day'],
            'second_pay_day' => [$semiMonthly, 'integer', 'between:1,31', $this->afterFirstPayday()],
            'cutoff_weekday' => [$weekly, 'integer', 'between:1,7'],
            'pay_weekday' => [$weekly, 'integer', 'between:1,7'],
            'move_payday_earlier' => ['required', 'boolean'],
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
            'first_cutoff_day.max' => 'Choose the 27th or earlier, so both periods fit in February.',
            'second_cutoff_day.gt' => 'The second cut-off must be later in the month than the first.',
            '*.required' => 'Choose an option.',
        ];
    }

    /**
     * Get every schedule column, with null for those the frequency leaves out.
     *
     * @return array<string, mixed>
     */
    public function schedule(): array
    {
        return [
            'first_cutoff_day' => null,
            'first_pay_day' => null,
            'second_cutoff_day' => null,
            'second_pay_day' => null,
            'cutoff_weekday' => null,
            'pay_weekday' => null,
            ...$this->validated(),
        ];
    }

    private function isFrequency(PayFrequency ...$frequencies): bool
    {
        return in_array($this->enum('frequency', PayFrequency::class), $frequencies, true);
    }

    /**
     * A payday earlier in the month than its cut-off falls in the next month.
     * The second payday has to come after the first, also in February.
     */
    private function afterFirstPayday(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $firstPayday = $this->integer('first_pay_day');
            $secondPayday = (int) $value;
            $first = min($firstPayday, 28) + ($firstPayday < $this->integer('first_cutoff_day') ? 28 : 0);
            $second = min($secondPayday, 28) + ($secondPayday < $this->integer('second_cutoff_day') ? 28 : 0);

            if ($second <= $first || $second - $first >= 28) {
                $fail('The second payday must come after the first and before the next one, also in February.');
            }
        };
    }
}
