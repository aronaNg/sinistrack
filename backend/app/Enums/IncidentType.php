<?php

namespace App\Enums;

enum IncidentType: string
{
    case Collision = 'collision';
    case Theft = 'theft';
    case Vandalism = 'vandalism';
    case Fire = 'fire';
    case NaturalDisaster = 'natural_disaster';
    case GlassBreakage = 'glass_breakage';
    case Other = 'other';
}
