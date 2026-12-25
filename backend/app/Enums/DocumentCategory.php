<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case Photo = 'photo';
    case AccidentReport = 'accident_report';
    case Invoice = 'invoice';
    case Quote = 'quote';
    case ExpertReport = 'expert_report';
    case Other = 'other';

    /**
     * Catégories qu'un expert peut déposer : les factures, devis et constats relèvent de la gestion.
     *
     * @return list<self>
     */
    public static function expertUploadable(): array
    {
        return [self::Photo, self::ExpertReport, self::Other];
    }
}