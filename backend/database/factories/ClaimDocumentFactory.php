<?php

namespace Database\Factories;

use App\Enums\DocumentCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ClaimDocument> */
class ClaimDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'uploaded_by' => User::factory()->manager(),
            'category' => DocumentCategory::Photo,
            'original_name' => fake()->word().'.jpg',
            'stored_path' => fn (array $attributes) => 'claims/'.$attributes['claim_id'].'/'.Str::uuid().'.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 2048,
        ];
    }
}