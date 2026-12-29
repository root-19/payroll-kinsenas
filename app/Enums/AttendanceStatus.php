<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Absent = 'absent';
    case RestDay = 'rest_day';
    case Holiday = 'holiday';
    case OnLeave = 'on_leave';

    public function label(): string
    {
        return match ($this) {
            self::RestDay => 'Rest day',
            self::OnLeave => 'On leave',
            default => ucfirst($this->value),
        };
    }

    /**
     * Get the choices for a select field.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status) => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
