import type { PayrollBreakdown } from '@/lib/ph-payroll';
import { computePayroll, roundCentavo } from '@/lib/ph-payroll';

/**
 * A fictional company used by every product mock. People, salaries and
 * activity are invented; pay figures are computed, never typed in.
 */
type Role = {
    department: string;
    salary: number;
    headcount: number;
    /** Month index (0 = January) of each person hired during the year. */
    hires: number[];
};

const roles: Role[] = [
    {
        department: 'Production',
        salary: 22_500,
        headcount: 14,
        hires: [2, 5, 8, 8],
    },
    { department: 'Production', salary: 32_000, headcount: 3, hires: [5] },
    { department: 'Logistics', salary: 24_000, headcount: 6, hires: [3, 10] },
    { department: 'Logistics', salary: 28_000, headcount: 2, hires: [] },
    { department: 'Sales', salary: 25_000, headcount: 8, hires: [1, 6, 9] },
    { department: 'Sales', salary: 45_000, headcount: 3, hires: [6] },
    { department: 'Finance and HR', salary: 38_000, headcount: 2, hires: [] },
    { department: 'Finance and HR', salary: 45_000, headcount: 2, hires: [4] },
    { department: 'Finance and HR', salary: 72_000, headcount: 1, hires: [] },
    { department: 'Management', salary: 95_000, headcount: 1, hires: [] },
    { department: 'Management', salary: 180_000, headcount: 1, hires: [] },
];

export const months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
] as const;

const headcountIn = (role: Role, month: number): number =>
    role.headcount - role.hires.filter((hired) => hired > month).length;

const sum = (values: number[]): number =>
    roundCentavo(values.reduce((total, value) => total + value, 0));

export const headcountByMonth = months.map((label, month) => ({
    label,
    value: sum(roles.map((role) => headcountIn(role, month))),
}));

export const payrollCostByMonth = months.map((label, month) => ({
    label,
    value: sum(roles.map((role) => role.salary * headcountIn(role, month))),
}));

const totalOf = (key: keyof PayrollBreakdown): number =>
    sum(roles.map((role) => computePayroll(role.salary)[key] * role.headcount));

export const companyTotals = {
    headcount: sum(roles.map((role) => role.headcount)),
    gross: totalOf('gross'),
    deductions: totalOf('deductions'),
    net: totalOf('net'),
    sss: totalOf('sss'),
    philHealth: totalOf('philHealth'),
    pagIbig: totalOf('pagIbig'),
    withholdingTax: totalOf('withholdingTax'),
};

export const employees = [
    {
        name: 'Liza Manalo',
        role: 'Store manager',
        department: 'Sales',
        salary: 45_000,
    },
    {
        name: 'Ramon Dizon',
        role: 'Line lead',
        department: 'Production',
        salary: 32_000,
    },
    {
        name: 'Grace Uy',
        role: 'HR manager',
        department: 'Finance and HR',
        salary: 72_000,
    },
    {
        name: 'Noel Bautista',
        role: 'Driver',
        department: 'Logistics',
        salary: 24_000,
    },
    {
        name: 'Tess Aquino',
        role: 'Payroll officer',
        department: 'Finance and HR',
        salary: 38_000,
    },
].map((employee) => ({ ...employee, pay: computePayroll(employee.salary) }));

export const featuredEmployee = employees[0];

export const attendanceByWeekday = [
    { label: 'Mon', value: 94 },
    { label: 'Tue', value: 97 },
    { label: 'Wed', value: 98 },
    { label: 'Thu', value: 96 },
    { label: 'Fri', value: 93 },
    { label: 'Sat', value: 89 },
];

export const overtimeByDepartment = [
    { label: 'Production', value: 126 },
    { label: 'Logistics', value: 84 },
    { label: 'Sales', value: 47 },
    { label: 'Finance and HR', value: 22 },
];

export const leaveDaysByType = [
    { label: 'Vacation', value: 148 },
    { label: 'Maternity', value: 105 },
    { label: 'Sick', value: 76 },
    { label: 'Emergency', value: 19 },
    { label: 'Paternity', value: 7 },
];
