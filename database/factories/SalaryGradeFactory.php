<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\SalaryGrade;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalaryGrade>
 */
class SalaryGradeFactory extends Factory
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
            'name' => fake()->unique()->words(3, true),
            'code' => null,
            'min_monthly_pay' => '20000.00',
            'max_monthly_pay' => '30000.00',
            'is_active' => true,
        ];
    }
}
