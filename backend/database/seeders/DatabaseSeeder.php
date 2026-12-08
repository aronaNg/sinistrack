<?php

namespace Database\Seeders;

use App\Models\Expert;
use App\Models\Insurer;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Seeder de démonstration ignoré en production.');

            return;
        }

        foreach ([
            ['Assurances Horizon', 'HORIZON'],
            ['Mutuelle des Alpes', 'ALPES'],
            ['Auto Sécurité', 'AUTOSEC'],
        ] as [$name, $code]) {
            Insurer::create(['name' => $name, 'code' => $code]);
        }

        User::factory()->admin()->create(['email' => 'admin@sinistrack.test']);
        User::factory()->manager()->create(['email' => 'manager@sinistrack.test']);
        User::factory()->supervisor()->create(['email' => 'supervisor@sinistrack.test']);

        foreach (range(1, 3) as $i) {
            Expert::factory()
                ->for(User::factory()->expert()->state(['email' => "expert{$i}@sinistrack.test"]), 'user')
                ->create();
        }
    }
}
