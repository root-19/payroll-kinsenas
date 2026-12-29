<?php

namespace App\Concerns;

use App\Enums\Plan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

trait HasTrial
{
    /**
     * Trial months are counted on the Philippine calendar, not in UTC.
     */
    private const string TRIAL_TIMEZONE = 'Asia/Manila';

    /**
     * Get the moment a trial started at the given time ends: one calendar
     * month later, or the last day of the next month when it is shorter.
     */
    public static function trialEndFor(CarbonInterface $start): CarbonImmutable
    {
        return $start->toImmutable()
            ->setTimezone(self::TRIAL_TIMEZONE)
            ->addMonthNoOverflow()
            ->setTimezone(config('app.timezone'));
    }

    /**
     * Format a trial date for display.
     */
    public static function formatTrialDate(CarbonInterface $date): string
    {
        return $date->toImmutable()->setTimezone(self::TRIAL_TIMEZONE)->format('j F Y');
    }

    /**
     * Put the account on a trial of the given plan, once per account.
     *
     * The attributes are set but not saved.
     */
    public function startTrial(Plan $plan): static
    {
        if ($this->trial_started_at !== null) {
            return $this;
        }

        $start = CarbonImmutable::now()->startOfSecond();

        return $this->forceFill([
            'plan' => $plan,
            'trial_started_at' => $start,
            'trial_ends_at' => self::trialEndFor($start),
        ]);
    }

    /**
     * Determine if the account is on a trial that has not ended.
     */
    public function onTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    /**
     * Determine if the account had a trial that has ended.
     */
    public function trialEnded(): bool
    {
        return $this->trial_ends_at !== null && ! $this->onTrial();
    }

    /**
     * Get the days left in the trial, counting a part day as one.
     */
    public function trialDaysLeft(): int
    {
        return $this->trial_ends_at !== null && $this->onTrial()
            ? (int) ceil(CarbonImmutable::now()->diffInDays($this->trial_ends_at))
            : 0;
    }

    /**
     * Get the trial details shared with the client.
     *
     * @return array{plan: string, active: bool, daysLeft: int, endsOn: string}|null
     */
    public function trialSummary(): ?array
    {
        if ($this->plan === null || $this->trial_ends_at === null) {
            return null;
        }

        return [
            'plan' => $this->plan->label(),
            'active' => $this->onTrial(),
            'daysLeft' => $this->trialDaysLeft(),
            'endsOn' => self::formatTrialDate($this->trial_ends_at),
        ];
    }
}
