import { CheckIcon } from 'lucide-react';
import { TrialCta } from '../cta';
import { Reveal } from '../reveal';
import { Container, SectionHeading } from '../section';

/** The screens named under each step are pages of the app. */
const steps = [
    {
        title: 'Set up your company',
        detail: 'Choose your type of business and Kinsena suggests departments, positions and work shifts to start from. Add the Philippine holidays and your leave types, then set how often you pay.',
        screens: [
            'Company Profile',
            'Departments and Positions',
            'Work Shifts',
            'Holidays and Leave Types',
            'Payroll Schedule',
        ],
    },
    {
        title: 'Add your employees',
        detail: 'Type them in, or fill in the Excel template and import it. Give each person a monthly, daily or hourly rate and their government numbers, then send the invite to the employee portal.',
        screens: [
            'Employees',
            'Import employees',
            'Shift Assignment',
            'Portal invite',
        ],
    },
    {
        title: 'Run payroll',
        detail: 'Start a run for the cut-off. Kinsena works out each payslip from attendance, leave, allowances and loans. Go through the list of things to check, then approve. Employees see their payslips right after.',
        screens: [
            'Payroll Runs',
            'To check',
            'Approve',
            'Payslips in the portal',
        ],
    },
];

export function HowItWorks() {
    return (
        <section
            id="how-it-works"
            aria-labelledby="how-heading"
            className="border-y border-line bg-panel"
        >
            <Container className="py-24 sm:py-32">
                <SectionHeading
                    id="how-heading"
                    title="Three steps to your first payroll"
                >
                    The dashboard lists the setup steps and ticks each one off
                    as you finish it.
                </SectionHeading>
                <Reveal>
                    <ol className="mt-14 grid lg:grid-cols-3">
                        {steps.map(({ title, detail, screens }, index) => (
                            <li
                                key={title}
                                className="flex flex-col border-t border-line py-9 lg:border-t-0 lg:border-l lg:px-9 lg:py-2 lg:first:border-l-0 lg:first:pl-0 lg:last:pr-0 2xl:px-14"
                            >
                                <span
                                    aria-hidden="true"
                                    className="gold-text text-6xl leading-none font-medium tracking-[-0.05em] 2xl:text-7xl"
                                >
                                    {index + 1}
                                </span>
                                <h3 className="mt-6 text-2xl font-medium tracking-[-0.03em] sm:text-3xl">
                                    {title}
                                </h3>
                                <p className="mt-3 max-w-[52ch] text-[17px] leading-relaxed text-ink-soft">
                                    {detail}
                                </p>
                                <ul className="mt-7 space-y-2.5 text-[15px]">
                                    {screens.map((screen) => (
                                        <li
                                            key={screen}
                                            className="flex items-center gap-3"
                                        >
                                            <CheckIcon
                                                className="size-4 shrink-0 text-gold-ink"
                                                strokeWidth={2.5}
                                                aria-hidden="true"
                                            />
                                            {screen}
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ol>
                </Reveal>
                <div className="mt-12 lg:mt-16">
                    <TrialCta label="Start with step 1" />
                </div>
            </Container>
        </section>
    );
}
