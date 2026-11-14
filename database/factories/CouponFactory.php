<?php

namespace Database\Factories;

use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Coupon> */
class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    public function definition(): array
    {
        return ['code' => 'CUPOM'.fake()->unique()->numberBetween(100, 99999), 'discount_pct' => 10, 'active' => true];
    }
}
