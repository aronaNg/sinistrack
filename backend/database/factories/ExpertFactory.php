<?php

namespace Database\Factories;

use App\Models\Expert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Expert> */
class ExpertFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->expert(),
            'registration_number' => 'EXP-'.fake()->unique()->numerify('######'),
            'specialization' => fake()->randomElement(['Carrosserie', 'Mécanique', 'Électrique / hybride', 'Poids lourds']),
            'phone' => fake()->phoneNumber(),
            'is_available' => true,
        ];
    }
}
