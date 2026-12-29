import type { LucideIcon } from 'lucide-react';
import {
    Baby,
    BadgeCheck,
    Banknote,
    Bell,
    Boxes,
    CalendarCheck,
    CalendarClock,
    CalendarPlus,
    Clock,
    FileDown,
    FileSignature,
    FileText,
    Fingerprint,
    FolderOpen,
    Hand,
    HandCoins,
    HeartPulse,
    House,
    IdCard,
    LockKeyhole,
    MapPin,
    Palmtree,
    Percent,
    ReceiptText,
    ScanFace,
    ScanSearch,
    ShieldCheck,
    Siren,
    Timer,
    TrendingUp,
    UserPen,
    Workflow,
    Scale,
} from 'lucide-react';

export type FeatureItem = { icon: LucideIcon; name: string; detail: string };

export const payrollFeatures: FeatureItem[] = [
    {
        icon: Banknote,
        name: 'Automatic Payroll',
        detail: 'Pulls in hours, leave and allowances for the cut-off.',
    },
    {
        icon: Scale,
        name: 'Gross & Net Pay',
        detail: 'Shows basic pay, additions and each deduction.',
    },
    {
        icon: ScanSearch,
        name: 'Payroll Preview',
        detail: 'Lists every employee’s pay before release.',
    },
    {
        icon: LockKeyhole,
        name: 'Payroll Lock',
        detail: 'Stops edits once a run is approved.',
    },
    {
        icon: ReceiptText,
        name: 'Payslip Generator',
        detail: 'Creates a payslip for each employee in the locked run.',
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
        name: 'Withholding Tax',
        detail: 'BIR monthly table in effect since January 2023.',
    },
    {
        icon: FileText,
        name: 'BIR 2316',
        detail: 'Pay and tax totals for each employee’s certificate.',
    },
    {
        icon: HandCoins,
        name: 'Loan Deductions',
        detail: 'SSS, Pag-IBIG and company loan payments.',
    },
];

export const timekeepingFeatures: FeatureItem[] = [
    {
        icon: Fingerprint,
        name: 'Biometric Integration',
        detail: 'Imports time logs from your devices.',
    },
    {
        icon: MapPin,
        name: 'GPS Attendance',
        detail: 'Records the location when field staff clock in.',
    },
    {
        icon: ScanFace,
        name: 'Face Recognition',
        detail: 'Checks the employee’s face at clock-in.',
    },
    {
        icon: Clock,
        name: 'Time Tracking',
        detail: 'Counts regular, late and undertime hours.',
    },
    {
        icon: CalendarClock,
        name: 'Shift Scheduling',
        detail: 'Plans day, mid and graveyard shifts.',
    },
    {
        icon: Timer,
        name: 'Overtime Approval',
        detail: 'Sends only approved hours to payroll.',
    },
];

export const leaveTypes: (FeatureItem & { used: number; total: number })[] = [
    {
        icon: Palmtree,
        name: 'Vacation Leave',
        detail: 'Accrued or granted yearly.',
        used: 6,
        total: 15,
    },
    {
        icon: HeartPulse,
        name: 'Sick Leave',
        detail: 'With medical certificate upload.',
        used: 2,
        total: 15,
    },
    {
        icon: Siren,
        name: 'Emergency Leave',
        detail: 'For urgent absences.',
        used: 1,
        total: 3,
    },
    {
        icon: Baby,
        name: 'Maternity Leave',
        detail: '105 days under RA 11210.',
        used: 0,
        total: 105,
    },
    {
        icon: Hand,
        name: 'Paternity Leave',
        detail: '7 days under RA 8187.',
        used: 0,
        total: 7,
    },
];

export const leaveWorkflow: FeatureItem = {
    icon: Workflow,
    name: 'Leave Approval Workflow',
    detail: 'Requests go from the employee to the manager, then HR. Approved days carry into the next payroll.',
};

export const employeeFeatures: FeatureItem[] = [
    {
        icon: IdCard,
        name: 'Employee Profiles',
        detail: 'Government numbers, contacts and pay history.',
    },
    {
        icon: FileSignature,
        name: 'Contracts',
        detail: 'Terms, renewals and end dates.',
    },
    {
        icon: FolderOpen,
        name: 'Documents',
        detail: 'IDs, clearances and memos.',
    },
    {
        icon: BadgeCheck,
        name: 'Performance',
        detail: 'Reviews and goals by period.',
    },
    {
        icon: TrendingUp,
        name: 'Promotions',
        detail: 'Dated role and salary changes.',
    },
    {
        icon: Boxes,
        name: 'Asset Tracking',
        detail: 'Laptops, phones and uniforms issued to each person.',
    },
];

export const selfServiceFeatures: FeatureItem[] = [
    {
        icon: ReceiptText,
        name: 'View Payslip',
        detail: 'Opens the payslip for each cut-off.',
    },
    {
        icon: CalendarPlus,
        name: 'File Leave',
        detail: 'Shows the leave balance before they pick dates.',
    },
    {
        icon: CalendarCheck,
        name: 'View Attendance',
        detail: 'Shows missing time logs before payday.',
    },
    {
        icon: FileDown,
        name: 'Download Tax Forms',
        detail: 'Saves BIR 2316 without a request to HR.',
    },
    {
        icon: UserPen,
        name: 'Update Profile',
        detail: 'Sends a new address or number to HR for approval.',
    },
    {
        icon: Bell,
        name: 'Notifications',
        detail: 'Payslips, approvals and schedule changes.',
    },
];
