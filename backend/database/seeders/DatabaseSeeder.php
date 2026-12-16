<?php

namespace Database\Seeders;

use App\Models\Expert;
use App\Models\Insurer;
use App\Models\User;
use Illuminate\Database\Seeder;
use App\Models\Client;
use App\Models\Vehicle;
use App\Services\NumberGenerator;
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $numbers = app(NumberGenerator::class);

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
        Client::factory()
            ->count(15)
            ->sequence(fn () => ['client_number' => sprintf('CLI-%06d', $numbers->next('client'))])
            ->create()
            ->each(fn (Client $client) => Vehicle::factory()
                ->count(fake()->numberBetween(1, 3))
                ->for($client)
                ->create());
    }
}
