<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Expert extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'registration_number', 'specialization', 'phone', 'is_available'];

    protected function casts(): array
    {
        return ['is_available' => 'boolean'];
    }

    /** Chaque mot doit correspondre au nom, à l'email, au numéro d'inscription ou à la spécialité. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        foreach (Like::words($term) as $word) {
            $like = Like::contains($word);

            $query->where(fn (Builder $q) => $q
                ->where('registration_number', 'like', $like)
                ->orWhere('specialization', 'like', $like)
                ->orWhereHas('user', fn (Builder $u) => $u
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like)));
        }

        return $query;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ExpertReport::class);
    }
}
