<?php

namespace App\Models;

use App\Enums\ClaimSeverity;
use App\Enums\ClaimStatus;
use App\Enums\IncidentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Claim extends Model
{
    use HasFactory;

    // Exclus : claim_number, manager_id, status, declaration_date, closed_at, archived_at
    // (posés par les Actions, jamais par la requête).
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
        ];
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
