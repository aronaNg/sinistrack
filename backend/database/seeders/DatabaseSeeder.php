<?php

namespace Database\Seeders;

use App\Actions\Claims\CreateClaim;
use App\Actions\Claims\TransitionClaim;
use App\Actions\Expertise\AssignExpert;
use App\Actions\Expertise\StartExpertise;
use App\Enums\ClaimSeverity;
use App\Enums\ClaimStatus;
use App\Enums\IncidentType;
use App\Models\Claim;
use App\Models\Client;
use App\Models\Expert;
use App\Models\Insurer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\NumberGenerator;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('Seeder de démonstration ignoré en production.');

            return;
        }

        // 1. Assureurs fictifs
        foreach ([
            ['Assurances Horizon', 'HORIZON'],
            ['Mutuelle des Alpes', 'ALPES'],
            ['Auto Sécurité', 'AUTOSEC'],
        ] as [$name, $code]) {
            Insurer::create(['name' => $name, 'code' => $code]);
        }

        // 2. Utilisateurs : un par rôle, plus trois experts
        User::factory()->admin()->create(['email' => 'admin@sinistrack.test']);
        $manager = User::factory()->manager()->create(['email' => 'manager@sinistrack.test']);
        User::factory()->supervisor()->create(['email' => 'supervisor@sinistrack.test']);

        foreach (range(1, 3) as $i) {
            Expert::factory()
                ->for(User::factory()->expert()->state(['email' => "expert{$i}@sinistrack.test"]), 'user')
                ->create();
        }

        // 3. Clients (numérotés par le vrai générateur) et leurs véhicules
        $numbers = app(NumberGenerator::class);

        Client::factory()
            ->count(15)
            ->sequence(fn () => ['client_number' => sprintf('CLI-%06d', $numbers->next('client'))])
            ->create()
            ->each(fn (Client $client) => Vehicle::factory()
                ->count(fake()->numberBetween(1, 3))
                ->for($client)
                ->create());

        // 4. Sinistres : créés par les vraies Actions, donc numéros, historique et audit sont cohérents
        $insurers = Insurer::all();
        $clients = Client::with('vehicles')->get();
        $createClaim = app(CreateClaim::class);
        $transition = app(TransitionClaim::class);

        $paths = [
            [], [], [], [],
            [ClaimStatus::UnderAnalysis], [ClaimStatus::UnderAnalysis],
            [ClaimStatus::UnderAnalysis], [ClaimStatus::UnderAnalysis],
            [ClaimStatus::UnderAnalysis, ClaimStatus::AwaitingExpertise],
            [ClaimStatus::UnderAnalysis, ClaimStatus::AwaitingExpertise],
            [ClaimStatus::UnderAnalysis, ClaimStatus::AwaitingExpertise],
            [ClaimStatus::Cancelled],
        ];

        foreach ($paths as $path) {
            $client = $clients->random();

            $claim = $createClaim->handle([
                'client_id' => $client->id,
                'vehicle_id' => $client->vehicles->random()->id,
                'insurer_id' => $insurers->random()->id,
                'policy_number' => 'POL-'.fake()->numerify('######'),
                'incident_date' => fake()->dateTimeBetween('-3 months', '-3 days'),
                'incident_location' => fake()->city(),
                'incident_type' => fake()->randomElement(IncidentType::cases())->value,
                'severity' => fake()->randomElement(ClaimSeverity::cases())->value,
                'description' => fake()->paragraph(),
                'estimated_amount' => fake()->randomFloat(2, 300, 15000),
                'due_at' => now()->addDays(fake()->numberBetween(-10, 20)),
            ], $manager);

            foreach ($path as $status) {
                $transition->handle(
                    $claim,
                    $status,
                    $manager,
                    $status === ClaimStatus::Cancelled ? 'Déclaration en double.' : null,
                );
            }
        }

        // 5. Expertises : une mission planifiée (expert1) et une mission démarrée (expert2)
        $experts = Expert::with('user')->orderBy('id')->get();
        $awaiting = Claim::where('status', ClaimStatus::AwaitingExpertise->value)->orderBy('id')->get();
        $assign = app(AssignExpert::class);

        $assign->handle($awaiting[0], $experts[0], now()->addDays(3), 'Expertise à domicile.', $manager);

        $assignment = $assign->handle($awaiting[1], $experts[1], now()->addDay(), null, $manager);
        app(StartExpertise::class)->handle($assignment, $experts[1]->user);
    }
}
