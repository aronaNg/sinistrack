<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'client_id', 'registration_number', 'brand', 'model', 'year', 'vin', 'mileage',
    ];

    protected function casts(): array
    {
        return ['year' => 'integer', 'mileage' => 'integer'];
    }

    /** Recherche d'immatriculation insensible aux tirets : « ab123cd » retrouve « AB-123-CD ». */
    public function scopeWherePlateLike(Builder $query, string $word): Builder
    {
        $compact = str_replace('-', '', $word);

        if ($compact === '') {
            return $query->where('registration_number', 'like', Like::contains($word));
        }

        return $query->where(fn (Builder $q) => $q
            ->where('registration_number', 'like', Like::contains($word))
            ->orWhereRaw("REPLACE(registration_number, '-', '') LIKE ?", [Like::contains($compact)]));
    }

    /** Chaque mot doit correspondre à l'immatriculation, au VIN, à la marque, au modèle ou au propriétaire. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        foreach (Like::words($term) as $word) {
            $like = Like::contains($word);

            $query->where(function (Builder $q) use ($like, $word) {
                $q->wherePlateLike($word)
                    ->orWhere('vin', 'like', $like)
                    ->orWhere('brand', 'like', $like)
                    ->orWhere('model', 'like', $like)
                    ->orWhereHas('client', fn (Builder $c) => $c
                        ->where('last_name', 'like', $like)
                        ->orWhere('first_name', 'like', $like));
            });
        }

        return $query;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }
}
