<?php

namespace Database\Factories;

use App\Models\Bl;
use App\Models\Container;
use App\Support\ContainerNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Container>
 */
class ContainerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $base = fake()->randomElement(['MSCU', 'MSKU', 'CMAU', 'TGHU']).fake()->unique()->numerify('######');

        return [
            'bl_id' => Bl::factory(),
            'container_number' => $base.ContainerNumber::checkDigit($base),
            'size_type' => fake()->randomElement(['20GP', '40GP', '40HC']),
        ];
    }
}
