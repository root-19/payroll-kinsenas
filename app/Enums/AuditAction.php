<?php

namespace App\Enums;

enum AuditAction: string
{
    case Added = 'added';
    case Changed = 'changed';
    case Deleted = 'deleted';
    case Imported = 'imported';
    case Exported = 'exported';
    case Viewed = 'viewed';
    case Filed = 'filed';
    case Calculated = 'calculated';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Reopened = 'reopened';
    case Paid = 'paid';
    case Closed = 'closed';
    case Invited = 'invited';
    case SignedIn = 'signed_in';
    case SignedOut = 'signed_out';
    case SignInFailed = 'sign_in_failed';

    public function label(): string
    {
        return match ($this) {
            self::SignInFailed => 'Failed sign-in',
            default => ucfirst(str_replace('_', ' ', $this->value)),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $action) => ['value' => $action->value, 'label' => $action->label()], self::cases());
    }
}
