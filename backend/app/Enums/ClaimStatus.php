<?php

namespace App\Enums;

enum ClaimStatus: string
{
    case Declared = 'declared';
    case UnderAnalysis = 'under_analysis';
    case AwaitingExpertise = 'awaiting_expertise';
    case ExpertiseScheduled = 'expertise_scheduled';
    case ExpertiseInProgress = 'expertise_in_progress';
    case ReportSubmitted = 'report_submitted';
    case AwaitingValidation = 'awaiting_validation';
    case Rejected = 'rejected';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Declared => 'Déclaré',
            self::UnderAnalysis => 'En cours d\'analyse',
            self::AwaitingExpertise => 'En attente d\'expertise',
            self::ExpertiseScheduled => 'Expertise planifiée',
            self::ExpertiseInProgress => 'Expertise en cours',
            self::ReportSubmitted => 'Rapport soumis',
            self::AwaitingValidation => 'En attente de validation',
            self::Rejected => 'Rejeté',
            self::Closed => 'Clôturé',
            self::Cancelled => 'Annulé',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }
}
