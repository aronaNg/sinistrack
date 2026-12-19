<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use App\Models\ExpertReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExpertReport> */
class ExpertReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'expert_id' => Expert::factory(),
            // L'affectation porte sur le même dossier et le même expert que le rapport
            'assignment_id' => fn (array $attributes) => Assignment::factory()->create([
                'claim_id' => $attributes['claim_id'],
                'expert_id' => $attributes['expert_id'],
            ])->id,
            'findings' => fake()->paragraph(),
            'damage_description' => fake()->paragraph(),
            'repair_estimate' => fake()->randomFloat(2, 300, 12000),
            'repair_duration_days' => fake()->numberBetween(1, 20),
            'recommendations' => fake()->sentence(),
            'status' => ReportStatus::Draft,
        ];
    }

    public function validated(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Validated,
            'submitted_at' => now()->subDay(),
            'validated_by' => User::factory()->manager(),
            'validated_at' => now(),
        ]);
    }
}
