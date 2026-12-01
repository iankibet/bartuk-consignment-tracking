<?php

namespace Database\Factories;

use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'kra_pin' => strtoupper(fake()->unique()->bothify('P#########?')),
            'contact_name' => fake()->name(),
            'phone' => fake()->numerify('+2547########'),
            'email' => fake()->companyEmail(),
            'address' => fake()->address(),
            'report_emails' => [fake()->companyEmail()],
            'is_active' => true,
        ];
    }
}
