<?php

namespace Database\Factories;

use App\Enums\AssignmentStatus;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Assignment> */
class AssignmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'expert_id' => Expert::factory(),
            'assigned_by' => User::factory()->manager(),
            'assigned_at' => now(),
            'status' => AssignmentStatus::Planned,
        ];
    }
}
