<?php

namespace App\Support;

final class Like
{
    /** Motif `%valeur%` sûr : les caractères joker saisis par l'utilisateur sont échappés. */
    public static function contains(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }

    /**
     * Découpe une recherche en mots (5 maximum).
     *
     * @return list<string>
     */
    public static function words(?string $term, int $max = 5): array
    {
        if ($term === null) {
            return [];
        }

        $words = preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($words, 0, $max);
    }
}
