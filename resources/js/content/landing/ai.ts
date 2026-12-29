import type { LucideIcon } from 'lucide-react';
import {
    Bot,
    ChartSpline,
    ClipboardCheck,
    MessageCircleQuestion,
    ReceiptText,
    ScanSearch,
} from 'lucide-react';
import { formatPeso, formatPesoWhole } from '@/lib/format';
import { computePayroll, roundCentavo } from '@/lib/ph-payroll';
import {
    companyTotals,
    featuredEmployee,
    overtimeByDepartment,
} from './sample-company';

export type AiFeature = {
    id: string;
    icon: LucideIcon;
    name: string;
    detail: string;
    prompt: string;
    answer: string;
    lines: { label: string; value: string }[];
};

const { pay, name } = featuredEmployee;
const raised = computePayroll(50_000);
const overtimeTotal = overtimeByDepartment.reduce(
    (total, { value }) => total + value,
    0,
);

/** Sample exchanges. Replies are illustrative; amounts come from ph-payroll. */
export const aiFeatures: AiFeature[] = [
    {
        id: 'payroll-assistant',
        icon: Bot,
        name: 'AI Payroll Assistant',
        detail: 'Answers questions about a payroll run.',
        prompt: 'What does December payroll come to?',
        answer: `December covers ${companyTotals.headcount} employees. Net pay is released across the two cut-offs.`,
        lines: [
            { label: 'Gross pay', value: formatPeso(companyTotals.gross) },
            {
                label: 'Deductions',
                value: formatPeso(companyTotals.deductions),
            },
            { label: 'Net pay', value: formatPeso(companyTotals.net) },
        ],
    },
    {
        id: 'payslip-explanation',
        icon: ReceiptText,
        name: 'AI Payslip Explanation',
        detail: 'Explains each deduction on a payslip.',
        prompt: 'Why is my take-home lower than my salary?',
        answer: `Your monthly salary is ${formatPeso(pay.gross)}. Four deductions come off it, and withholding tax is the largest.`,
        lines: [
            { label: 'Withholding tax', value: formatPeso(pay.withholdingTax) },
            { label: 'SSS', value: formatPeso(pay.sss) },
            { label: 'PhilHealth', value: formatPeso(pay.philHealth) },
            { label: 'Pag-IBIG', value: formatPeso(pay.pagIbig) },
        ],
    },
    {
        id: 'attendance-insights',
        icon: ScanSearch,
        name: 'AI Attendance Insights',
        detail: 'Points out overtime, lates and absences by team.',
        prompt: 'Where is overtime building up?',
        answer: `The team logged ${overtimeTotal} overtime hours this month. Production logged the most.`,
        lines: overtimeByDepartment
            .slice(0, 3)
            .map(({ label, value }) => ({ label, value: `${value} hours` })),
    },
    {
        id: 'salary-forecast',
        icon: ChartSpline,
        name: 'AI Salary Forecast',
        detail: 'Estimates the monthly cost of a raise or a new hire.',
        prompt: `What if ${name.split(' ')[0]} moves to ${formatPesoWhole(raised.gross)}?`,
        answer: 'SSS and Pag-IBIG stay the same because this salary is already at both ceilings. PhilHealth and withholding tax go up.',
        lines: [
            {
                label: 'Added gross pay',
                value: formatPeso(roundCentavo(raised.gross - pay.gross)),
            },
            {
                label: 'Added deductions',
                value: formatPeso(
                    roundCentavo(raised.deductions - pay.deductions),
                ),
            },
            {
                label: 'Added take-home',
                value: formatPeso(roundCentavo(raised.net - pay.net)),
            },
        ],
    },
    {
        id: 'hr-chatbot',
        icon: MessageCircleQuestion,
        name: 'AI HR Chatbot',
        detail: 'Answers leave and policy questions.',
        prompt: 'How many vacation days do I have left?',
        answer: 'You have used 6 of your 15 vacation days this year. I can start a leave request for you.',
        lines: [
            { label: 'Used', value: '6 days' },
            { label: 'Remaining', value: '9 days' },
        ],
    },
    {
        id: 'compliance-checker',
        icon: ClipboardCheck,
        name: 'AI Compliance Checker',
        detail: 'Flags missing government numbers and pending approvals.',
        prompt: 'Is this run ready to lock?',
        answer: 'Two records need attention before you lock.',
        lines: [
            { label: 'Missing PhilHealth number', value: '1 employee' },
            { label: 'Overtime not yet approved', value: '1 request' },
        ],
    },
];
