<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Department;
use App\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Position>
 */
class PositionFactory extends Factory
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
            'department_id' => fn (array $attributes) => Department::factory()->create([
                'company_id' => $attributes['company_id'],
            ])->id,
            'salary_grade_id' => null,
            'title' => fake()->unique()->words(3, true),
            'is_active' => true,
        ];
    }
}
