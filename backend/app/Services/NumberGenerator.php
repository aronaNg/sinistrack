<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class NumberGenerator
{
    /**
     * Retourne le prochain numéro de la séquence (`$name`, `$scope`), en démarrant à 1.
     *
     * À appeler dans la transaction qui crée l'enregistrement : la ligne de séquence reste
     * verrouillée jusqu'à la validation, donc deux créations simultanées ne peuvent pas obtenir
     * le même numéro, et un numéro n'est consommé que si la création est validée (pas de trou).
     * Spécifique à MySQL (LAST_INSERT_ID(expr)).
     */
    public function next(string $name, string $scope = ''): int
    {
        $now = now()->toDateTimeString();

        DB::statement(
            'INSERT INTO number_sequences (name, scope, current_value, created_at, updated_at)
             VALUES (?, ?, LAST_INSERT_ID(1), ?, ?)
             ON DUPLICATE KEY UPDATE current_value = LAST_INSERT_ID(current_value + 1), updated_at = ?',
            [$name, $scope, $now, $now, $now],
        );

        return (int) DB::selectOne('SELECT LAST_INSERT_ID() AS value')->value;
    }
}
