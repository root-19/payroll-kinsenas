import { formatDate, formatRange, formatShortDate } from '@/lib/dates';

/** 1 to "1 day", 2.50 to "2.5 days" */
export const formatLeaveDays = (days: number): string =>
    `${days} ${days === 1 ? 'day' : 'days'}`;

/** One date, or first to last. */
export const formatLeaveDates = (leave: {
    start_date: string;
    end_date: string;
    half_day?: string | null;
}): string => {
    if (leave.start_date !== leave.end_date) {
        return formatRange(leave.start_date, leave.end_date);
    }

    return leave.half_day
        ? `${formatShortDate(leave.start_date)}, ${leave.half_day.toLowerCase()}`
        : formatShortDate(leave.start_date);
};

export type Balance = {
    year: number;
    is_set_up: boolean;
    entitlement: number | null;
    carried: number;
    carried_expires_on: string | null;
    expired: number;
    adjusted: number;
    used: number;
    pending: number;
    available: number;
};

/** What a request does to the balance of each year it touches. */
export type BalanceEffect = {
    year: number;
    days: number;
    available: number;
    after: number;
    is_set_up: boolean;
};

/** Where the available days come from, in words. */
export const balanceParts = (balance: Balance): string =>
    [
        balance.entitlement === null
            ? 'Not set up'
            : `${balance.entitlement} for the year`,
        balance.carried > 0 &&
            `${balance.carried} carried over${balance.carried_expires_on ? `, usable until ${formatDate(balance.carried_expires_on.slice(0, 10))}` : ''}`,
        balance.expired > 0 && `${balance.expired} expired`,
        balance.adjusted !== 0 &&
            `${balance.adjusted > 0 ? '+' : ''}${balance.adjusted} adjusted`,
    ]
        .filter(Boolean)
        .join('; ');

type LeaveRules = {
    balance_basis: string;
    days_per_year: string;
    eligibility: string;
    eligibility_months: string;
    unused_policy: string;
    is_paid: boolean;
};

const LEGAL_DAYS: Record<string, number> = {
    'service-incentive': 5,
    maternity: 105,
    paternity: 7,
    'solo-parent': 7,
    vawc: 10,
};

/**
 * Where a leave type gives less than the law. These warn only: the owner may
 * have a reason, such as a better plan that covers the same days.
 */
export const legalWarnings = (law: string | null, rules: LeaveRules) => {
    if (law === null) {
        return [];
    }

    const months = Number(rules.eligibility_months);
    const isYearly = rules.balance_basis === 'yearly';
    const isPerBirth = law === 'maternity' || law === 'paternity';
    const service = { 'service-incentive': 12, 'solo-parent': 6 }[law];

    return [
        !rules.is_paid && 'The law makes this a paid leave.',
        LEGAL_DAYS[law] !== undefined &&
            Number(rules.days_per_year) < LEGAL_DAYS[law] &&
            `The law gives ${LEGAL_DAYS[law]} days.`,
        isPerBirth &&
            rules.balance_basis !== 'event' &&
            'The law gives these days for each delivery, so choose "Each time it happens".',
        service !== undefined &&
            isYearly &&
            (rules.eligibility === 'regular' ||
                (rules.eligibility === 'months' && months > service)) &&
            `The law gives this after ${service} months of service, also to people who are not regular.`,
        law === 'service-incentive' &&
            isYearly &&
            rules.unused_policy !== 'cash' &&
            'Employees may have unused service incentive leave converted to cash at the end of the year. Check with HR before you choose something else.',
    ].filter((warning) => typeof warning === 'string');
};
