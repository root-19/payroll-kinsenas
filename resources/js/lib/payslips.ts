import { formatRange } from '@/lib/dates';

/** One line of the payslip list in the portal. */
export type PayslipSummary = {
    id: number;
    is_thirteenth_month: boolean;
    start: string;
    end: string;
    payday: string;
    gross: string;
    net: string;
};

/** What a payslip pays for: a cut-off, or the 13th month pay of a year. */
export const payslipPeriod = (payslip: {
    is_thirteenth_month: boolean;
    start: string;
    end: string;
}): string =>
    payslip.is_thirteenth_month
        ? `13th month pay ${payslip.end.slice(0, 4)}`
        : formatRange(payslip.start, payslip.end);
