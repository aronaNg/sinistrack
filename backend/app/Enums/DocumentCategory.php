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
}
