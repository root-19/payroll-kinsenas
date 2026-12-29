<?php

namespace App\Support;

use App\Support\Presets\Preset;

/**
 * Leave types most Philippine employers start with.
 *
 * Figures for the leaves required by law were checked against the statutes in
 * December 2026:
 * - Service incentive leave: Labor Code (PD 442), Article 95. Bills to raise it
 *   to 10 days had not become law.
 * - Maternity leave: RA 11210, sections 3 and 5.
 *   https://lawphil.net/statutes/repacts/ra2019/ra_11210_2019.html
 * - Paternity leave: RA 8187, section 2.
 *   https://lawphil.net/statutes/repacts/ra1996/ra_8187_1996.html
 * - Parental leave for solo parents: RA 8972, section 8, as amended by RA 11861.
 *   https://lawphil.net/statutes/repacts/ra2022/ra_11861_2022.html
 * - Leave for victims of violence against women and children: RA 9262, section 43.
 *   https://lawphil.net/statutes/repacts/ra2004/ra_9262_2004.html
 * - Special leave for women: RA 9710, section 18, "two (2) months", entered here
 *   as 60 days.
 *   https://lawphil.net/statutes/repacts/ra2009/ra_9710_2009.html
 *
 * Counting and unused days follow the same laws and DOLE's 2024 Handbook on
 * Workers' Statutory Monetary Benefits:
 * - Maternity days run "in a continuous and uninterrupted manner" (RA 11210,
 *   section 3), so rest days and holidays count.
 * - RA 8187 gives "seven (7) days" without saying whether rest days count. The
 *   preset counts work days, which is the more generous reading.
 * - Maternity and paternity leave do not depend on employment status (RA 11210,
 *   section 4 for government; the handbook, paternity leave, part B).
 * - Unused service incentive leave is commutable to cash at the end of the year.
 *   Unused paternity, solo parent, VAWC and special leave is not.
 *
 * Vacation, sick and emergency leave are company policy. No law sets their
 * days, so theirs are only starting figures.
 */
final class CommonLeaveTypes
{
    public const string WITHOUT_PAY = 'without-pay';

    /**
     * Get the leave the law requires, for warnings while a form is filled in.
     *
     * @return array<string, string> Preset keys by name in lower case
     */
    public static function lawNames(): array
    {
        return array_column(array_map(
            fn (array $leave) => ['name' => mb_strtolower($leave['name']), 'key' => $leave['key']],
            array_filter(self::all(), fn (array $leave) => $leave['law'] !== null),
        ), 'key', 'name');
    }

    /**
     * Get the key of the leave the law requires, from the preset it was added
     * from or its name. Null for company policy.
     */
    public static function law(?string $presetKey, string $name): ?string
    {
        foreach (self::all() as $leave) {
            if ($leave['law'] !== null
                && ($presetKey === $leave['key'] || ($presetKey === null && mb_strtolower($name) === mb_strtolower($leave['name'])))) {
                return $leave['key'];
            }
        }

        return null;
    }

    /**
     * Get the leave types for review. Leaves the law requires are selected;
     * company policy ones are not, so nobody grants them by accident.
     *
     * @return list<Preset>
     */
    public static function presets(): array
    {
        return array_map(function (array $leave): Preset {
            $rules = $leave['rules'];
            $notes = $leave['law'] === null ? $leave['notes'] : "{$leave['law']}. {$leave['notes']}";

            return new Preset($leave['key'], [
                'name' => $leave['name'],
                'code' => $leave['code'],
                'days_per_year' => rtrim(rtrim($leave['days'], '0'), '.'),
                'balance_basis' => $rules['balance_basis'] ?? 'yearly',
                'counts_calendar_days' => $rules['counts_calendar_days'] ?? false,
                'eligibility' => $rules['eligibility'] ?? 'regular',
                'eligibility_months' => $rules['eligibility_months'] ?? null,
                'first_year' => 'full',
                'unused_policy' => $rules['unused_policy'] ?? 'forfeit',
                'carry_max_days' => null,
                'carry_expires' => null,
                'is_paid' => $leave['key'] !== self::WITHOUT_PAY,
                'notes' => $notes,
                'is_active' => true,
            ], hint: $notes, selected: $leave['law'] !== null || $leave['key'] === self::WITHOUT_PAY);
        }, self::all());
    }

    /**
     * @return list<array{key: string, name: string, code: string, days: string, law: string|null, notes: string, rules: array{balance_basis?: string, counts_calendar_days?: bool, eligibility?: string, eligibility_months?: int, unused_policy?: string}}>
     */
    private static function all(): array
    {
        return [
            [
                'key' => 'service-incentive',
                'name' => 'Service Incentive Leave',
                'code' => 'SIL',
                'days' => '5.00',
                'law' => 'Labor Code, Art. 95',
                'notes' => 'After 1 year of service. Not required if you already give at least 5 days of paid vacation leave, or regularly employ fewer than 10 people.',
                'rules' => ['eligibility' => 'months', 'eligibility_months' => 12, 'unused_policy' => 'cash'],
            ],
            [
                'key' => 'maternity',
                'name' => 'Maternity Leave',
                'code' => 'ML',
                'days' => '105.00',
                'law' => 'RA 11210',
                'notes' => 'Calendar days for each childbirth. Solo parents get 15 more. 60 days for miscarriage or emergency termination.',
                'rules' => ['balance_basis' => 'event', 'counts_calendar_days' => true, 'eligibility' => 'everyone'],
            ],
            [
                'key' => 'paternity',
                'name' => 'Paternity Leave',
                'code' => 'PL',
                'days' => '7.00',
                'law' => 'RA 8187',
                'notes' => 'For each of the first 4 deliveries of the lawful wife he lives with.',
                'rules' => ['balance_basis' => 'event', 'eligibility' => 'everyone'],
            ],
            [
                'key' => 'solo-parent',
                'name' => 'Solo Parent Leave',
                'code' => 'SPL',
                'days' => '7.00',
                'law' => 'RA 11861',
                'notes' => 'Working days each year, after 6 months of service. Unused days do not carry over.',
                'rules' => ['eligibility' => 'months', 'eligibility_months' => 6],
            ],
            [
                'key' => 'vawc',
                'name' => 'VAWC Leave',
                'code' => 'VAWC',
                'days' => '10.00',
                'law' => 'RA 9262',
                'notes' => 'For women who are victims of violence. A protection order can extend it.',
                'rules' => ['balance_basis' => 'event', 'eligibility' => 'everyone'],
            ],
            [
                'key' => 'special-women',
                'name' => 'Special Leave for Women',
                'code' => 'SLW',
                'days' => '60.00',
                'law' => 'RA 9710',
                'notes' => '2 months after surgery for a gynecological disorder, with at least 6 months of service in the last 12.',
                'rules' => ['balance_basis' => 'event', 'counts_calendar_days' => true, 'eligibility' => 'everyone'],
            ],
            [
                'key' => 'vacation',
                'name' => 'Vacation Leave',
                'code' => 'VL',
                'days' => '5.00',
                'law' => null,
                'notes' => 'Company policy. No law sets the days.',
                'rules' => [],
            ],
            [
                'key' => 'sick',
                'name' => 'Sick Leave',
                'code' => 'SL',
                'days' => '5.00',
                'law' => null,
                'notes' => 'Company policy. No law sets the days.',
                'rules' => [],
            ],
            [
                'key' => 'emergency',
                'name' => 'Emergency Leave',
                'code' => 'EL',
                'days' => '3.00',
                'law' => null,
                'notes' => 'Company policy. No law sets the days.',
                'rules' => [],
            ],
            [
                'key' => self::WITHOUT_PAY,
                'name' => 'Leave Without Pay',
                'code' => 'LWOP',
                'days' => '0.00',
                'law' => null,
                'notes' => 'Unpaid and without a limit. Use it when someone has no days left.',
                'rules' => ['balance_basis' => 'none', 'eligibility' => 'everyone'],
            ],
        ];
    }
}
