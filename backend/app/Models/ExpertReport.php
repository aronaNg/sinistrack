<?php

namespace App\Models;

use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpertReport extends Model
{
    use HasFactory;

    // Exclus : status, rejection_reason, submitted_at, validated_by, validated_at
    // (workflow géré par les Actions submit / validate / reject).
    protected $fillable = [
        'claim_id', 'expert_id', 'assignment_id', 'findings', 'damage_description',
        'repair_estimate', 'repair_duration_days', 'recommendations',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'repair_estimate' => 'decimal:2',
            'repair_duration_days' => 'integer',
            'submitted_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function expert(): BelongsTo
    {
        return $this->belongsTo(Expert::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
