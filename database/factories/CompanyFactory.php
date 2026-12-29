<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
        ];
    }

    /**
     * Make the user the owner of the company.
     */
    public function ownedBy(User $user): static
    {
        return $this->state(['owner_id' => $user->id])
            ->afterCreating(fn (Company $company) => $user->company()->associate($company)->save());
    }
}
