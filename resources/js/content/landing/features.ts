import type { LucideIcon } from 'lucide-react';
import {
    Baby,
    CalendarCheck,
    CalendarClock,
    CalendarPlus,
    ClipboardList,
    FileSpreadsheet,
    Gift,
    Hand,
    HandCoins,
    HeartPulse,
    History,
    House,
    ListChecks,
    LockKeyhole,
    Mail,
    MapPin,
    Network,
    Palmtree,
    Percent,
    ReceiptText,
    Scale,
    ShieldCheck,
    Smartphone,
    Timer,
    UserPen,
    Wallet,
} from 'lucide-react';

export type FeatureItem = { icon: LucideIcon; name: string; detail: string };

/*
 * Every item below names something the app does today. Check the matching
 * page before adding one.
 */

export const payrollFeatures: FeatureItem[] = [
    {
        icon: Scale,
        name: 'Pay worked out from attendance',
        detail: 'Days worked, lates, undertime, holiday pay, night differential and approved overtime.',
    },
    {
        icon: ListChecks,
        name: 'A list of what to check',
        detail: 'A missing time out or overtime still waiting for approval is flagged beside the employee.',
    },
    {
        icon: LockKeyhole,
        name: 'Draft, approve, paid',
        detail: 'Approving locks the figures and releases the payslips. Reopening a run asks for a reason.',
    },
    {
        icon: Wallet,
        name: 'Allowances and bonuses',
        detail: 'Set them once, taxable or not, and they are added to each payroll they fall in.',
    },
    {
        icon: ReceiptText,
        name: 'Payslips',
        detail: 'One per employee, with year-to-date totals. Print it or download the PDF.',
    },
];

export const complianceFeatures: FeatureItem[] = [
    {
        icon: ShieldCheck,
        name: 'SSS',
        detail: '5% employee share of the monthly salary credit.',
    },
    {
        icon: HeartPulse,
        name: 'PhilHealth',
        detail: '5% premium, split equally with the employer.',
    },
    {
        icon: House,
        name: 'Pag-IBIG',
        detail: '2% of pay, up to the ₱10,000 fund salary.',
    },
    {
        icon: Percent,
        name: 'Withholding tax',
        detail: 'BIR table in effect since January 2023.',
    },
    {
        icon: HandCoins,
        name: 'Loans and cash advances',
        detail: 'SSS, Pag-IBIG and company loans, deducted until the balance is zero.',
    },
    {
        icon: Gift,
        name: '13th month pay',
        detail: 'Its own payroll run, from the basic pay earned in the year.',
    },
];

export const timekeepingFeatures: FeatureItem[] = [
    {
        icon: Smartphone,
        name: 'Time clock on the phone',
        detail: 'Employees time in and out from the portal, on one phone they register.',
    },
    {
        icon: MapPin,
        name: 'Work sites',
        detail: 'Give each site a location and a radius. Block or flag a time-in from outside it.',
    },
    {
        icon: ClipboardList,
        name: 'Daily attendance sheet',
        detail: 'Or enter time in and time out for the whole team yourself.',
    },
    {
        icon: CalendarClock,
        name: 'Shift schedules',
        detail: 'Assign shifts by week, or shuffle them so people take turns. The week downloads as a PDF.',
    },
    {
        icon: Timer,
        name: 'Overtime approval',
        detail: 'Overtime is paid only after you approve it.',
    },
];

/** Names, days and laws as the app suggests them on the Leave Types page. */
export const leaveTypes: (FeatureItem & { used: number; total: number })[] = [
    {
        icon: Palmtree,
        name: 'Service Incentive Leave',
        detail: 'Labor Code, Art. 95',
        used: 2,
        total: 5,
    },
    {
        icon: HeartPulse,
        name: 'Sick Leave',
        detail: 'Company policy',
        used: 1,
        total: 5,
    },
    {
        icon: Baby,
        name: 'Maternity Leave',
        detail: 'RA 11210',
        used: 0,
        total: 105,
    },
    {
        icon: Hand,
        name: 'Paternity Leave',
        detail: 'RA 8187',
        used: 0,
        total: 7,
    },
];

export const employeeFeatures: FeatureItem[] = [
    {
        icon: FileSpreadsheet,
        name: 'Import from Excel or CSV',
        detail: 'Download the template, fill it in and upload it. Export the list any time.',
    },
    {
        icon: Network,
        name: 'Departments, positions, salary grades',
        detail: 'Suggested from your type of business, then edited to fit.',
    },
    {
        icon: History,
        name: 'Audit log',
        detail: 'Each change is kept with who made it and when. Entries cannot be edited.',
    },
];

export const selfServiceFeatures: FeatureItem[] = [
    {
        icon: ReceiptText,
        name: 'Payslips',
        detail: 'Opens each approved payslip and downloads it as a PDF.',
    },
    {
        icon: CalendarPlus,
        name: 'File leave',
        detail: 'Shows the balance before they pick dates. They can attach a file.',
    },
    {
        icon: CalendarCheck,
        name: 'Attendance',
        detail: 'Lists their days for the cut-off, so gaps are seen before payday.',
    },
    {
        icon: Smartphone,
        name: 'Time in and out',
        detail: 'From the home screen of the portal, if you turn the time clock on.',
    },
    {
        icon: UserPen,
        name: 'Profile',
        detail: 'They keep their own contact details and photo up to date.',
    },
    {
        icon: Mail,
        name: 'Invite by email',
        detail: 'You send an invite link. They set their own password.',
    },
];

/** The four reports and their views, as listed on the Reports page. */
export const reports = [
    {
        name: 'Payroll',
        views: ['By employee', 'By department', 'By payroll', 'Loan balances'],
    },
    {
        name: 'Contributions',
        views: ['Summary', 'SSS', 'PhilHealth', 'Pag-IBIG', 'Withholding tax'],
    },
    {
        name: 'Employees',
        views: ['Master list', 'Headcount', 'Hires and exits'],
    },
    {
        name: 'Leave',
        views: ['Balances', 'Days taken', 'By leave type'],
    },
] as const;
