<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\PayrollSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollSchedule>
 */
class PayrollScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            ...PayrollSchedule::defaults(),
            'cutoff_weekday' => null,
            'pay_weekday' => null,
        ];
    }
}
