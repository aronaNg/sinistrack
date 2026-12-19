<?php

namespace Database\Factories;

use App\Models\Claim;
use App\Models\ClaimNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ClaimNote> */
class ClaimNoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'user_id' => User::factory()->manager(),
            'content' => fake()->sentence(),
            'is_internal' => true,
        ];
    }
}
