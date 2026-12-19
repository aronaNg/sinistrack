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

    /**
     * Toutes les transitions que le workflow autorise depuis ce statut, quel que soit l'acteur.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Declared => [self::UnderAnalysis, self::Cancelled],
            self::UnderAnalysis => [self::AwaitingExpertise, self::Cancelled],
            self::AwaitingExpertise => [self::ExpertiseScheduled, self::Cancelled],
            self::ExpertiseScheduled => [self::ExpertiseInProgress, self::AwaitingExpertise, self::Cancelled],
            self::ExpertiseInProgress => [self::ReportSubmitted, self::Cancelled],
            self::ReportSubmitted => [self::AwaitingValidation, self::Cancelled],
            self::AwaitingValidation => [self::Closed, self::Rejected, self::Cancelled],
            self::Rejected => [self::ExpertiseInProgress, self::Cancelled],
            self::Closed, self::Cancelled => [],
        };
    }

    /**
     * Transitions qu'un gestionnaire ou un administrateur peut demander directement à l'API.
     * Les autres (affectation, début d'expertise, soumission ou rejet d'un rapport) sont
     * déclenchées par le processus d'expertise.
     *
     * @return list<self>
     */
    public function manualTransitions(): array
    {
        return match ($this) {
            self::Declared => [self::UnderAnalysis, self::Cancelled],
            self::UnderAnalysis => [self::AwaitingExpertise, self::Cancelled],
            self::ReportSubmitted => [self::AwaitingValidation, self::Cancelled],
            self::AwaitingValidation => [self::Closed, self::Cancelled],
            self::AwaitingExpertise, self::ExpertiseScheduled, self::ExpertiseInProgress, self::Rejected => [self::Cancelled],
            self::Closed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
