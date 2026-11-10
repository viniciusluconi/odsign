<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return ['name' => 'Plano '.fake()->word(), 'price' => 49.9, 'cycle' => 'monthly', 'max_users' => 5, 'max_envelopes_month' => 100, 'active' => true];
    }
}
