<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Check the number of digits. Spaces and dashes are allowed.
 */
class PrivateNumberDigits implements ValidationRule
{
    public function __construct(
        private readonly string $label,
        private readonly int $min,
        private readonly int $max,
    ) {}

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = is_string($value) ? $value : '';
        $digits = strlen((string) preg_replace('/\D/', '', $value));

        if (preg_match('/^[\d\s-]+$/', $value) !== 1 || $digits < $this->min || $digits > $this->max) {
            $count = $this->min === $this->max ? (string) $this->min : "{$this->min} to {$this->max}";

            $fail("Check the {$this->label}. It has {$count} digits, with or without dashes.");
        }
    }
}
