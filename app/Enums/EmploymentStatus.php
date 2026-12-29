<?php

namespace App\Enums;

enum EmploymentStatus: string
{
    case Probationary = 'probationary';
    case Regular = 'regular';
    case Contractual = 'contractual';
    case ProjectBased = 'project_based';
    case Seasonal = 'seasonal';
    case PartTime = 'part_time';

    public function label(): string
    {
        return match ($this) {
            self::ProjectBased => 'Project-based',
            self::PartTime => 'Part-time',
            default => ucfirst($this->value),
        };
    }
}
