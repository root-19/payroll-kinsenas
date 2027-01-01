<?php

namespace App\Enums;

enum AuditModule: string
{
    case Account = 'account';
    case Company = 'company';
    case Employees = 'employees';
    case Attendance = 'attendance';
    case Leave = 'leave';
    case Payroll = 'payroll';
    case Reports = 'reports';
    case Portal = 'portal';
    case BankRecon = 'bank_recon';
    case AuditLogs = 'audit_logs';

    public function label(): string
    {
        return match ($this) {
            self::Account => 'Sign-in and security',
            self::Company => 'Company setup',
            self::Portal => 'Employee portal',
            self::BankRecon => 'Bank record',
            self::AuditLogs => 'Audit logs',
            default => ucfirst($this->value),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $module) => ['value' => $module->value, 'label' => $module->label()], self::cases());
    }
}
