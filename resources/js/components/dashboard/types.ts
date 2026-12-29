import type { PayPeriod } from '@/types';

export type SetupStep = {
    key: string;
    label: string;
    action: string;
    count: number | null;
    done: boolean;
    href: string;
};

/** Decimal amounts, as sent by the server. */
export type MonthlyPay = {
    gross: string;
    sss: string;
    philHealth: string;
    pagIbig: string;
    withholdingTax: string;
    deductions: string;
    net: string;
};

export type EmployeePay = {
    id: number;
    name: string;
    initials: string;
    photo: string | null;
    position: string | null;
    pay: MonthlyPay;
};

export type PayrollEstimate = {
    headcount: number;
    gross: string;
    deductions: string;
    net: string;
    /** The first few active employees, by last name. */
    employees: EmployeePay[];
};

/** What the latest approved payroll paid to an employee. */
export type ApprovedPayslip = {
    id: number;
    runId: number;
    employeeId: number;
    start: string;
    end: string;
    gross: string;
    sss: string;
    philHealth: string;
    pagIbig: string;
    withholdingTax: string;
    other: string;
    net: string;
};

export type ApprovedPayroll = {
    /** Null until a payroll paid this month is approved. */
    month: {
        runs: number;
        gross: string;
        deductions: string;
        net: string;
    } | null;
    /** Gross pay from January to December, null without a payroll. */
    costs: (string | null)[];
    payslips: ApprovedPayslip[];
};

/** People by what was recorded today. Present leaves out the late ones. */
export type AttendanceToday = {
    present: number;
    late: number;
    absent: number;
    onLeave: number;
    off: number;
    total: number;
};

/**
 * Net is null when a month does not split into equal shares. It is an estimate
 * until the payroll is approved.
 */
export type Cutoff = PayPeriod & { net: string | null; isApproved: boolean };

export type Holiday = {
    id: number;
    name: string;
    date: string;
    type: 'regular' | 'special_non_working' | 'special_working';
    typeLabel: string;
};
