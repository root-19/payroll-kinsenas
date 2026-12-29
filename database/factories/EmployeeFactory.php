<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryType;
use App\Models\Company;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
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
            'employee_number' => fake()->unique()->numerify('EMP-#####'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'date_hired' => '2024-01-15',
            'employment_status' => EmploymentStatus::Regular,
            'status' => EmployeeStatus::Active,
            'salary_type' => SalaryType::Monthly,
            'basic_pay' => '25000.00',
        ];
    }
}
