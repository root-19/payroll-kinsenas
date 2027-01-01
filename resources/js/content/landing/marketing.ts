export type Plan = {
    name: string;
    audience: string;
    price: string;
    unit: string;
    note?: string;
    cta: 'signup' | 'trial' | 'contact';
    ctaLabel: string;
    highlighted: boolean;
    includes: string[];
};

/**
 * Free trial terms, shown beside the sign-up buttons. The FAQ entry in
 * faq.json states the same terms. The 1 month Professional trial is what
 * app/Actions/Fortify/CreateNewUser.php starts for a new account.
 */
export const trialTerms =
    'New accounts get Professional free for 1 month, then ₱500 per month.';

/**
 * The only place plan names and prices are written. The register page reads
 * this list too (content/auth.ts).
 *
 * The names match app/Enums/Plan.php. Everything else here is a PLACEHOLDER
 * to confirm before launch:
 * - The prices exist only in this file. The app has no billing yet.
 * - The app does not limit features by plan, so the `includes` lists are a
 *   proposed split, not something the app enforces.
 */
export const plans: Plan[] = [
    {
        name: 'Starter',
        audience: 'For a small team moving off spreadsheets',
        price: '₱250',
        unit: 'per month',
        cta: 'signup',
        ctaLabel: 'Start free',
        highlighted: false,
        includes: [
            'Payroll runs and payslip PDFs',
            'SSS, PhilHealth, Pag-IBIG and withholding tax',
            'Leave requests and balances',
            'Employee portal',
        ],
    },
    {
        name: 'Professional',
        audience: 'For companies with shifts and more than one work site',
        price: '₱500',
        unit: 'per month',
        note: 'Free for 1 month on a new account',
        cta: 'trial',
        ctaLabel: 'Start free',
        highlighted: true,
        includes: [
            'Everything in Starter',
            'Phone time clock with work sites',
            'Shift schedules and overtime approval',
            'Reports in PDF, Excel and CSV',
            'Audit log of every change',
        ],
    },
    {
        name: 'Enterprise',
        audience: 'For larger companies',
        price: 'Custom',
        unit: 'quoted for your company',
        cta: 'contact',
        ctaLabel: 'Contact us',
        highlighted: false,
        includes: [
            'Everything in Professional',
            'A price quoted for your headcount',
        ],
    },
];
