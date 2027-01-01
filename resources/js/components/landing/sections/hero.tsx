import { trialTerms } from '@/content/landing/marketing';
import { Cta, TrialCta } from '../cta';
import { PayrollRun } from '../mocks/payroll-run';
import { Container } from '../section';

const facts = [
    {
        name: 'Contributions and tax',
        detail: 'SSS, PhilHealth, Pag-IBIG and BIR withholding tax in every run',
    },
    {
        name: 'Pay schedules',
        detail: 'Twice a month, once a month or every week',
    },
    {
        name: 'Salary types',
        detail: 'Monthly, daily or hourly rates',
    },
    {
        name: 'Files',
        detail: 'Payslips as PDF. Reports as PDF, Excel or CSV',
    },
];

export function Hero() {
    return (
        <section aria-labelledby="hero-heading">
            <Container className="pt-10 pb-16 sm:pt-14 sm:pb-20 xl:pt-16">
                <div className="grid gap-x-12 gap-y-12 xl:grid-cols-[minmax(0,0.8fr)_minmax(0,1.25fr)] xl:items-center 2xl:grid-cols-[minmax(0,0.8fr)_minmax(0,1.5fr)] 2xl:gap-x-20">
                    <div>
                        <p className="text-[15px] font-semibold text-gold-ink">
                            Payroll for small businesses in the Philippines
                        </p>
                        <h1
                            id="hero-heading"
                            className="mt-5 text-[clamp(2.75rem,10.5vw,5.5rem)] leading-[1] font-medium tracking-[-0.05em] xl:text-[clamp(3.5rem,4.7vw,5.5rem)]"
                        >
                            Payroll done before the{' '}
                            <span className="gold-text">kinsenas</span>.
                        </h1>
                        <p className="mt-7 max-w-[54ch] text-lg leading-relaxed text-ink-soft 2xl:text-xl 2xl:leading-relaxed">
                            Kinsena computes each cut-off from your attendance
                            and approved leave. It deducts SSS, PhilHealth,
                            Pag-IBIG, withholding tax and loans, then gives
                            every employee a payslip.
                        </p>
                        <div className="mt-9 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                            <TrialCta className="h-14 px-9 text-base" />
                            <Cta
                                href="#how-it-works"
                                tone="outline"
                                className="h-14 px-9 text-base"
                            >
                                See how it works
                            </Cta>
                        </div>
                        <p className="mt-5 max-w-[44ch] text-[15px] text-ink-soft">
                            {trialTerms}
                        </p>
                    </div>
                    <PayrollRun />
                </div>

                <dl className="mt-14 grid gap-x-10 border-t border-line sm:mt-20 sm:grid-cols-2 xl:grid-cols-4">
                    {facts.map(({ name, detail }) => (
                        <div
                            key={name}
                            className="border-b border-line py-5 xl:border-b-0 xl:pb-0"
                        >
                            <dt className="font-semibold">{name}</dt>
                            <dd className="mt-1 max-w-[36ch] text-[15px] text-ink-soft">
                                {detail}
                            </dd>
                        </div>
                    ))}
                </dl>
            </Container>
        </section>
    );
}
