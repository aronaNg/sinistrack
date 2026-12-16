<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    private const MODELS = [
        'Renault' => ['Clio', 'Mégane', 'Captur'],
        'Peugeot' => ['208', '308', '3008'],
        'Citroën' => ['C3', 'C4'],
        'Volkswagen' => ['Golf', 'Polo'],
        'Toyota' => ['Yaris', 'Corolla'],
    ];

    public function definition(): array
    {
        $brand = fake()->randomElement(array_keys(self::MODELS));

        return [
            'client_id' => Client::factory(),
            'registration_number' => fake()->unique()->regexify('[A-HJ-NP-TV-Z]{2}-[0-9]{3}-[A-HJ-NP-TV-Z]{2}'),
            'brand' => $brand,
            'model' => fake()->randomElement(self::MODELS[$brand]),
            'year' => fake()->numberBetween(2008, (int) now()->year),
            'vin' => fake()->unique()->regexify('[A-HJ-NPR-Z0-9]{17}'),
            'mileage' => fake()->numberBetween(5000, 250000),
        ];
    }
}
