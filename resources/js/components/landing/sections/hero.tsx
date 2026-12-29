import { trialTerms } from '@/content/landing/marketing';
import { TrialCta } from '../cta';
import { MonthBrain } from '../month-brain';
import { Container } from '../section';

export function Hero() {
    return (
        <section aria-labelledby="hero-heading">
            <Container className="grid items-center gap-x-12 gap-y-14 pt-12 pb-20 sm:pt-16 lg:min-h-[min(calc(100svh-4.5rem),54rem)] lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:py-12 2xl:gap-x-20">
                <div>
                    <h1
                        id="hero-heading"
                        className="text-[clamp(2.75rem,11.5vw,6rem)] leading-[1] font-medium tracking-[-0.05em] lg:text-[clamp(3.75rem,6.1vw,7.5rem)]"
                    >
                        Payroll and HR, done before the{' '}
                        <span className="gold-text">kinsenas</span>.
                    </h1>
                    <p className="mt-8 max-w-[56ch] text-lg leading-relaxed text-ink-soft 2xl:text-xl 2xl:leading-relaxed">
                        Modern payroll and HR management for Philippine
                        businesses. Kinsena automates payroll from attendance
                        and leave records, computes government contributions and
                        tax, and includes employee self-service and AI-powered
                        HR.
                    </p>
                    <div className="mt-10 flex flex-wrap items-center gap-x-7 gap-y-4">
                        <TrialCta className="h-14 w-full px-9 text-base sm:w-auto" />
                        <p className="max-w-[32ch] text-[15px] text-ink-soft">
                            {trialTerms}
                        </p>
                    </div>
                </div>
                <MonthBrain className="mx-auto w-full max-w-[28rem] text-ink lg:max-w-[46rem]" />
            </Container>
        </section>
    );
}
