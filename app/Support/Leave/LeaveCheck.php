<?php

namespace App\Support\Leave;

/**
 * The result of checking a request before it is filed or approved.
 */
final readonly class LeaveCheck
{
    /**
     * @param  array<string, string>  $errors  By form field
     * @param  list<string>  $overLimit  Why it goes past the balance or limit
     * @param  list<array{year: int, days: float, available: float, after: float, is_set_up: bool}>  $balances
     */
    public function __construct(
        public ?LeaveCount $count,
        public array $errors = [],
        public array $overLimit = [],
        public array $balances = [],
    ) {}
}
