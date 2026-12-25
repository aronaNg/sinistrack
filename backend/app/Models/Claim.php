<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimSeverity;
use App\Enums\ClaimStatus;
use App\Enums\IncidentType;
use App\Enums\UserRole;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Claim extends Model
{
    use HasFactory;

    // Exclus : claim_number, manager_id, status, declaration_date, closed_at, archived_at
    // (posés par les Actions, jamais par la requête). client_id et vehicle_id ne sont
    // renseignés qu'à la création.
    protected $fillable = [
        'insurer_id', 'client_id', 'vehicle_id', 'policy_number', 'incident_date',
        'incident_location', 'description', 'incident_type', 'severity',
        'estimated_amount', 'due_at',
    ];

    protected function casts(): array
    {
        return [
            'incident_date' => 'datetime',
            'declaration_date' => 'datetime',
            'due_at' => 'datetime',
            'closed_at' => 'datetime',
            'archived_at' => 'datetime',
            'incident_type' => IncidentType::class,
            'severity' => ClaimSeverity::class,
            'status' => ClaimStatus::class,
            'estimated_amount' => 'decimal:2',
            'overdue_notified_for' => 'datetime',
        ];
    }

    /** En retard : échéance dépassée et dossier ni clôturé ni annulé. */
    public function getIsOverdueAttribute(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast() && ! $this->status->isFinal();
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->whereNotIn('status', [ClaimStatus::Closed->value, ClaimStatus::Cancelled->value]);
    }

    /** Un expert ne voit que les dossiers où il a une affectation non annulée. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasRole(UserRole::Expert)) {
            return $query->whereHas('assignments', fn (Builder $a) => $a
                ->where('expert_id', $user->expert?->id)
                ->where('status', '!=', AssignmentStatus::Cancelled->value));
        }

        return $query;
    }

    /** Chaque mot doit correspondre au numéro, au lieu, à la police, au client ou à l'immatriculation. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        foreach (Like::words($term) as $word) {
            $like = Like::contains($word);

            $query->where(function (Builder $q) use ($like, $word) {
                $q->where('claim_number', 'like', $like)
                    ->orWhere('incident_location', 'like', $like)
                    ->orWhere('policy_number', 'like', $like)
                    ->orWhereHas('client', fn (Builder $c) => $c
                        ->where('last_name', 'like', $like)
                        ->orWhere('first_name', 'like', $like)
                        ->orWhere('client_number', 'like', $like))
                    ->orWhereHas('vehicle', fn (Builder $v) => $v->wherePlateLike($word));
            });
        }

        return $query;
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Insurer::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ExpertReport::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ClaimDocument::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ClaimStatusHistory::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ClaimNote::class);
    }
}
