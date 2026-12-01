<?php

namespace Database\Factories;

use App\Models\Bl;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bl>
 */
class BlFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'bl_number' => strtoupper(fake()->unique()->bothify('MEDU#########')),
            'client_id' => Client::factory(),
            'mode' => 'sea',
            'clearance_route' => 'icd',
            'consignee' => fake()->company(),
            'goods_description' => fake()->words(4, true),
            'remarshalling_free_days' => 4,
            'storage_free_days' => 4,
            'allocated_at' => now()->toDateString(),
        ];
    }
}
