<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'first_name', 'last_name', 'email', 'phone', 'address', 'postal_code', 'city',
    ];

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /** Chaque mot doit correspondre à au moins un champ (nom, contact, adresse, numéro, immatriculation). */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        foreach (Like::words($term) as $word) {
            $like = Like::contains($word);

            $query->where(function (Builder $q) use ($like, $word) {
                $q->where('last_name', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('client_number', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('postal_code', 'like', $like)
                    ->orWhereHas('vehicles', fn (Builder $v) => $v->wherePlateLike($word));
            });
        }

        return $query;
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }
}
