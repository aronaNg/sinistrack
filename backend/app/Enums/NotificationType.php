<?php

namespace App\Enums;

enum NotificationType: string
{
    case ExpertAssigned = 'expert_assigned';
    case AssignmentCancelled = 'assignment_cancelled';
    case ReportSubmitted = 'report_submitted';
    case ReportValidated = 'report_validated';
    case ReportRejected = 'report_rejected';
    case ClaimOverdue = 'claim_overdue';

    public function message(string $claimNumber): string
    {
        return match ($this) {
            self::ExpertAssigned => "Vous avez été affecté au dossier {$claimNumber}.",
            self::AssignmentCancelled => "Votre affectation au dossier {$claimNumber} a été annulée.",
            self::ReportSubmitted => "Un rapport d'expertise a été soumis pour le dossier {$claimNumber}.",
            self::ReportValidated => "Votre rapport pour le dossier {$claimNumber} a été validé.",
            self::ReportRejected => "Votre rapport pour le dossier {$claimNumber} a été rejeté : une correction est demandée.",
            self::ClaimOverdue => "Le dossier {$claimNumber} est en retard.",
        };
    }
}
