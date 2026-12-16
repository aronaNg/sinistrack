<?php

namespace Database\Factories;

use App\Enums\ClaimSeverity;
use App\Enums\ClaimStatus;
use App\Enums\IncidentType;
use App\Models\Claim;
use App\Models\Client;
use App\Models\Insurer;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Claim> */
class ClaimFactory extends Factory
{
    public function definition(): array
    {
        $incident = fake()->dateTimeBetween('-6 months', '-2 days');

        return [
            'claim_number' => 'CLM-'.now()->year.'-'.fake()->unique()->numerify('9#####'),
            'insurer_id' => Insurer::factory(),
            'client_id' => Client::factory(),
            // Le véhicule appartient au client du sinistre
            'vehicle_id' => fn (array $attributes) => Vehicle::factory()->create(['client_id' => $attributes['client_id']])->id,
            'manager_id' => User::factory()->manager(),
            'incident_date' => $incident,
            'declaration_date' => (clone $incident)->modify('+1 day'),
            'incident_location' => fake()->city(),
            'description' => fake()->paragraph(),
            'incident_type' => fake()->randomElement(IncidentType::cases()),
            'severity' => fake()->randomElement(ClaimSeverity::cases()),
            'status' => ClaimStatus::Declared,
        ];
    }
}
