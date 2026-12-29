/**
 * Philippine monthly payroll estimates: employee share only.
 *
 * Every payroll figure on the landing page comes from this file, so the mocks
 * and the calculator can never disagree. It is a marketing estimate, not the
 * payroll engine: it ignores 13th month pay, de minimis benefits, overtime,
 * minimum-wage exemption and year-end annualisation.
 *
 * Rates checked December 2026:
 * - SSS: Circular 2024-006, effective 1 January 2025. 15% of the monthly
 *   salary credit (10% employer, 5% employee), MSC 5,000 to 35,000.
 *   https://www.grantthornton.com.ph/insights/articles-and-updates1/tax-notes/sss-implements-revised-contribution-rates-for-2025/
 * - PhilHealth: 5% premium split equally, income floor 10,000 and ceiling
 *   100,000 (minimum premium 500, maximum 5,000).
 *   https://www.philhealth.gov.ph/advisories/2025/PA2025-0002.pdf
 *   https://www.philhealth.gov.ph/advisories/2026/PA2026-0042.pdf
 * - Pag-IBIG: Circular 460, effective February 2024. Maximum fund salary
 *   10,000; employee share 2%, or 1% for pay of 1,500 and below.
 *   https://www.forvismazars.com/ph/en/insights/hr-payroll-alerts/pag-ibig-circular-460
 * - Withholding tax: BIR RR 11-2018, Annex E, monthly table effective
 *   1 January 2023 onwards (RA 10963, TRAIN).
 *   https://sweldoph.com/guides/bir-withholding-tax
 */

export type PayrollBreakdown = {
    gross: number;
    sss: number;
    philHealth: number;
    pagIbig: number;
    contributions: number;
    taxable: number;
    withholdingTax: number;
    deductions: number;
    net: number;
};

const SSS = { rate: 0.05, step: 500, min: 5_000, max: 35_000 } as const;
const PHILHEALTH = { rate: 0.025, min: 10_000, max: 100_000 } as const;
const PAG_IBIG = {
    rate: 0.02,
    lowRate: 0.01,
    lowPayLimit: 1_500,
    max: 10_000,
} as const;

/** Monthly table: tax = base + rate x (taxable - over). */
const TAX_BRACKETS = [
    { over: 666_667, base: 183_541.8, rate: 0.35 },
    { over: 166_667, base: 33_541.8, rate: 0.3 },
    { over: 66_667, base: 8_541.8, rate: 0.25 },
    { over: 33_333, base: 1_875, rate: 0.2 },
    { over: 20_833, base: 0, rate: 0.15 },
] as const;

const clamp = (value: number, min: number, max: number): number =>
    Math.min(Math.max(value, min), max);

/** Round to the centavo, nudged so that x.xx5 rounds up despite floats. */
export const roundCentavo = (value: number): number =>
    Math.round((value + Number.EPSILON) * 100 + 1e-7) / 100;

/** Brackets run from 250 below each credit to 249.99 above it. */
export const sssSalaryCredit = (salary: number): number =>
    clamp(Math.floor(salary / SSS.step + 0.5) * SSS.step, SSS.min, SSS.max);

export const sssEmployeeShare = (salary: number): number =>
    salary <= 0 ? 0 : roundCentavo(sssSalaryCredit(salary) * SSS.rate);

export const philHealthEmployeeShare = (salary: number): number =>
    salary <= 0
        ? 0
        : roundCentavo(
              clamp(salary, PHILHEALTH.min, PHILHEALTH.max) * PHILHEALTH.rate,
          );

export const pagIbigEmployeeShare = (salary: number): number => {
    if (salary <= 0) {
        return 0;
    }

    const rate =
        salary <= PAG_IBIG.lowPayLimit ? PAG_IBIG.lowRate : PAG_IBIG.rate;

    return roundCentavo(Math.min(salary, PAG_IBIG.max) * rate);
};

export const monthlyWithholdingTax = (taxable: number): number => {
    const bracket = TAX_BRACKETS.find(({ over }) => taxable > over);

    return bracket
        ? roundCentavo(bracket.base + (taxable - bracket.over) * bracket.rate)
        : 0;
};

export function computePayroll(monthlySalary: number): PayrollBreakdown {
    const gross = roundCentavo(Math.max(0, monthlySalary));
    const sss = sssEmployeeShare(gross);
    const philHealth = philHealthEmployeeShare(gross);
    const pagIbig = pagIbigEmployeeShare(gross);
    const contributions = roundCentavo(sss + philHealth + pagIbig);
    const taxable = roundCentavo(Math.max(0, gross - contributions));
    const withholdingTax = monthlyWithholdingTax(taxable);
    const deductions = roundCentavo(contributions + withholdingTax);

    return {
        gross,
        sss,
        philHealth,
        pagIbig,
        contributions,
        taxable,
        withholdingTax,
        deductions,
        net: roundCentavo(gross - deductions),
    };
}

/** Split a monthly amount across the two cut-offs without losing a centavo. */
export const splitCutoffs = (amount: number): [number, number] => {
    const first = roundCentavo(amount / 2);

    return [first, roundCentavo(amount - first)];
};
