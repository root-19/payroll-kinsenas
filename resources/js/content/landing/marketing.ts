/**
 * PLACEHOLDER: fictional company names. Replace with real customers, used with
 * their permission, before launch.
 */
export const trustedBy = [
    'ABC Manufacturing',
    'Prime Logistics',
    'Tech Solutions',
    'Retail Corp',
    'Construction Inc',
    'Healthcare Group',
] as const;

export const comparison = [
    {
        traditional: 'Manual Excel',
        traditionalDetail: 'Formulas copied from last month',
        kinsena: 'Automated',
        kinsenaDetail: 'Hours and leave go into the run',
    },
    {
        traditional: 'Errors',
        traditionalDetail: 'Found by employees on payday',
        kinsena: 'Accurate',
        kinsenaDetail: 'Every deduction shown in preview',
    },
    {
        traditional: 'Delayed Payroll',
        traditionalDetail: 'Waiting on time cards and sign-offs',
        kinsena: 'Fast',
        kinsenaDetail: 'Payslips are ready once you lock',
    },
    {
        traditional: 'Paper Documents',
        traditionalDetail: 'Payslips and 2316s in folders',
        kinsena: 'Cloud-Based',
        kinsenaDetail: 'Records open from any device',
    },
] as const;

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
 * Free trial terms, shown beside each "Start Free Trial" button. The FAQ entry
 * in faq.json states the same terms.
 */
export const trialTerms =
    'New accounts get Professional free for 1 month, then ₱500 per month.';

/** Flat monthly prices. */
export const plans: Plan[] = [
    {
        name: 'Starter',
        audience: 'For small teams leaving spreadsheets',
        price: '₱250',
        unit: 'per month',
        cta: 'signup',
        ctaLabel: 'Get Started',
        highlighted: false,
        includes: [
            'Automatic payroll and payslips',
            'SSS, Pag-IBIG, PhilHealth and tax',
            'Leave management',
            'Employee self-service',
        ],
    },
    {
        name: 'Professional',
        audience: 'For growing companies with shifts and branches',
        price: '₱500',
        unit: 'per month',
        note: 'Free for 1 month on a new account',
        cta: 'trial',
        ctaLabel: 'Start Free Trial',
        highlighted: true,
        includes: [
            'Everything in Starter',
            'Biometric, GPS and face attendance',
            'Shift scheduling and overtime approval',
            'Analytics and BIR 2316',
            'AI payroll and HR features',
        ],
    },
    {
        name: 'Enterprise',
        audience: 'For groups with several entities',
        price: 'Custom',
        unit: 'quoted for your company',
        cta: 'contact',
        ctaLabel: 'Contact us',
        highlighted: false,
        includes: [
            'Everything in Professional',
            'Multiple companies and pay groups',
            'Custom approval workflows',
            'Help with data migration',
        ],
    },
];

/**
 * PLACEHOLDER: these testimonials are fictional. The people do not exist and
 * the companies are the placeholder names above. Replace every entry with a
 * real, consented quote (or remove the section) before the site goes public.
 * Never add Review or AggregateRating structured data for them.
 */
export const testimonials = [
    {
        quote: 'Payday used to mean two late nights with a spreadsheet. Now we read the preview, fix what it flags, and lock the run before lunch.',
        name: 'Carmela Ortega',
        role: 'HR Manager',
        company: 'ABC Manufacturing',
        rating: 5,
    },
    {
        quote: 'Drivers clock in from the road and check their own payslips. The questions at my desk have mostly stopped.',
        name: 'Paolo Ramirez',
        role: 'Operations Head',
        company: 'Prime Logistics',
        rating: 5,
    },
    {
        quote: 'I can see how each deduction was computed. That made it easy to explain the switch to our staff.',
        name: 'Joy Villanueva',
        role: 'Finance Lead',
        company: 'Retail Corp',
        rating: 4,
    },
];
