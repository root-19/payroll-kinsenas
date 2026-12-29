<?php

namespace App\Support\Leave;

use App\Support\PayPeriods;

/**
 * One employee's days of one leave type in one year.
 *
 * Carried days are used first. After their expiry date only the ones already
 * used by then still count. "Early" days fall on or before that date.
 */
final readonly class BalanceSummary
{
    public function __construct(
        public int $year,
        public ?int $id = null,
        public ?float $entitlement = null,
        public float $carried = 0,
        public ?string $carriedExpiresOn = null,
        public float $adjusted = 0,
        public float $used = 0,
        public float $pending = 0,
        public float $usedEarly = 0,
        public float $pendingEarly = 0,
    ) {}

    public function isSetUp(): bool
    {
        return $this->entitlement !== null;
    }

    /**
     * Get the carried days that can no longer be used.
     */
    public function expired(?string $today = null): float
    {
        if ($this->carriedExpiresOn === null || ($today ?? PayPeriods::today()->toDateString()) <= $this->carriedExpiresOn) {
            return 0;
        }

        return max(0, $this->carried - $this->usedEarly - $this->pendingEarly);
    }

    public function available(): float
    {
        return $this->total() - $this->expired() - $this->used - $this->pending;
    }

    /**
     * Get all days given, used or not.
     */
    public function total(): float
    {
        return ($this->entitlement ?? 0) + $this->adjusted + $this->carried;
    }

    /**
     * Get how many days a request goes past this balance.
     *
     * @param  array<string, float>  $days  The request's days by date
     * @param  bool  $countPending  Off when approving: only approved leave has a claim
     */
    public function shortBy(array $days, bool $countPending = true): float
    {
        $requested = array_sum($days);
        $all = $requested + $this->used + ($countPending ? $this->pending : 0);

        if ($this->carriedExpiresOn === null) {
            return max(0, $all - $this->total());
        }

        $early = $this->usedEarly + ($countPending ? $this->pendingEarly : 0)
            + array_sum(array_filter($days, fn (string $date) => $date <= $this->carriedExpiresOn, ARRAY_FILTER_USE_KEY));

        return max(0, $all - ($this->total() - $this->carried + min($this->carried, $early)));
    }

    /**
     * @return array<string, float|int|string|bool|null>
     */
    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'is_set_up' => $this->isSetUp(),
            'entitlement' => $this->entitlement,
            'carried' => $this->carried,
            'carried_expires_on' => $this->carriedExpiresOn,
            'expired' => $this->expired(),
            'adjusted' => $this->adjusted,
            'used' => $this->used,
            'pending' => $this->pending,
            'available' => $this->available(),
        ];
    }
}
