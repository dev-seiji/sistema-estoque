<?php

namespace Database\Factories;

use App\Models\Firearm;
use App\Models\Owner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Firearm>
 */
class FirearmFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => Owner::factory(),
            'type' => 'pistola',
            'brand' => 'TAURUS',
            'model' => 'G2C',
            'caliber' => '9MM',
            'serial_number' => strtoupper(fake()->unique()->bothify('??######')),
            'registry_system' => 'sinarm',
            'registry_number' => fake()->numerify('##########'),
        ];
    }
}
