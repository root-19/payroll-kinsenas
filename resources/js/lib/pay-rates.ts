/**
 * Form preview of App\Support\PayRates, which explains the formula and its
 * source. Works in whole centavos, so the two always agree.
 */
export type SalaryType = 'monthly' | 'daily' | 'hourly';

export type PayRates = Record<SalaryType, string>;

const HOURS_PER_DAY = 8n;

/** Paid days per year in the DOLE handbook, with the work week each one fits. */
export const DAY_FACTORS = [
    { days: '261', label: 'Five-day week, two unpaid rest days' },
    { days: '313', label: 'Six-day week, one unpaid rest day' },
    { days: '365', label: 'Every day paid, rest days included' },
];

/** Reads "25,000.50" as 2500050n, or null while it is not a valid amount. */
const toUnits = (text: string, decimals: number): bigint | null => {
    const clean = text.trim();
    const plain = /^\d{1,3}(,\d{3})+(\.\d+)?$/.test(clean)
        ? clean.replaceAll(',', '')
        : clean;
    const match = /^(\d{1,8})(?:\.(\d*))?$/.exec(plain);

    if (!match || (match[2] ?? '').length > decimals) {
        return null;
    }

    return BigInt(match[1] + (match[2] ?? '').padEnd(decimals, '0'));
};

const toText = (centavos: bigint): string => {
    const digits = String(centavos).padStart(3, '0');

    return `${digits.slice(0, -2)}.${digits.slice(-2)}`;
};

/** Rounds half up. */
const divide = (amount: bigint, by: bigint): string =>
    toText((2n * amount + by) / (2n * by));

export function payRates(
    type: SalaryType,
    basicPay: string,
    daysPerYear: string,
): PayRates | null {
    const pay = toUnits(basicPay, 2);
    // Tenths of a day, because a company may use 305.5.
    const days = toUnits(daysPerYear, 1);

    if (!pay || !days) {
        return null;
    }

    if (type === 'monthly') {
        const yearly = pay * 12n * 10n;

        return {
            monthly: toText(pay),
            daily: divide(yearly, days),
            hourly: divide(yearly, days * HOURS_PER_DAY),
        };
    }

    const daily = type === 'daily' ? pay : pay * HOURS_PER_DAY;

    return {
        monthly: divide(daily * days, 120n),
        daily: toText(daily),
        hourly: type === 'hourly' ? toText(pay) : divide(pay, HOURS_PER_DAY),
    };
}

/**
 * The lowest pay of a salary grade in the given salary type. Rounds up, so the
 * monthly equivalent never lands a centavo under the grade.
 */
export function startingPay(
    type: SalaryType,
    minMonthlyPay: string,
    daysPerYear: string,
): string | null {
    const minimum = toUnits(minMonthlyPay, 2);
    const days = toUnits(daysPerYear, 1);

    if (!minimum || !days) {
        return null;
    }

    if (type === 'monthly') {
        return toText(minimum);
    }

    const by = type === 'daily' ? days : days * HOURS_PER_DAY;

    return toText((minimum * 120n + by - 1n) / by);
}

/** 313.0 to 313 */
export const formatDays = (days: string): string => String(Number(days));

/** Says how the monthly equivalent compares with the salary grade, if outside it. */
export const gradeWarning = (
    monthly: string,
    grade: { min_monthly_pay: string; max_monthly_pay: string },
): 'below' | 'above' | null => {
    if (Number(monthly) < Number(grade.min_monthly_pay)) {
        return 'below';
    }

    return Number(monthly) > Number(grade.max_monthly_pay) ? 'above' : null;
};
