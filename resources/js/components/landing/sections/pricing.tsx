import { CheckIcon } from 'lucide-react';
import { plans } from '@/content/landing/marketing';
import { cn } from '@/lib/utils';
import { ContactCta, TrialCta } from '../cta';
import { Reveal } from '../reveal';
import { Container, SectionHeading } from '../section';

export function Pricing() {
    return (
        <section
            id="pricing"
            aria-labelledby="pricing-heading"
            className="border-t border-line"
        >
            <Container className="py-24 sm:py-32">
                <SectionHeading
                    id="pricing-heading"
                    title="Flat monthly pricing"
                >
                    Every plan computes SSS, PhilHealth, Pag-IBIG and
                    withholding tax.
                </SectionHeading>
                <Reveal className="mt-14 grid items-stretch gap-5 lg:grid-cols-[1fr_1.12fr_1fr] lg:gap-0">
                    {plans.map((plan, index) => {
                        const PlanCta =
                            plan.cta === 'contact' ? ContactCta : TrialCta;

                        return (
                            <article
                                key={plan.name}
                                aria-labelledby={`plan-${plan.name}`}
                                className={cn(
                                    'flex flex-col rounded-3xl border p-7 sm:p-9 min-[106.25rem]:p-11',
                                    plan.highlighted
                                        ? 'relative z-10 shadow-soft gold-frame'
                                        : 'border-line lg:my-7',
                                    index === 0 &&
                                        'lg:rounded-r-none lg:border-r-0',
                                    index === 2 &&
                                        'lg:rounded-l-none lg:border-l-0',
                                )}
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <h3
                                        id={`plan-${plan.name}`}
                                        className="text-xl font-semibold tracking-[-0.02em]"
                                    >
                                        {plan.name}
                                    </h3>
                                    {plan.highlighted && (
                                        <span className="text-[13px] font-semibold text-gold-ink">
                                            Recommended
                                        </span>
                                    )}
                                </div>
                                <p className="mt-2 text-[15px] text-ink-soft lg:min-h-11">
                                    {plan.audience}
                                </p>
                                <div className="grid flex-1 content-start gap-x-10 min-[106.25rem]:grid-cols-[0.85fr_1fr]">
                                    <div>
                                        <p className="mt-7">
                                            <span className="text-5xl font-medium tracking-[-0.05em] 2xl:text-6xl">
                                                {plan.price}
                                            </span>
                                            <span className="mt-2 block text-[15px] text-ink-soft">
                                                {plan.unit}
                                            </span>
                                            {plan.note && (
                                                <span className="mt-3 block text-[15px] font-semibold text-gold-ink">
                                                    {plan.note}
                                                </span>
                                            )}
                                        </p>
                                        <PlanCta
                                            label={plan.ctaLabel}
                                            tone={
                                                plan.highlighted
                                                    ? 'gold'
                                                    : 'outline'
                                            }
                                            className="mt-8 w-full"
                                        />
                                    </div>
                                    <ul
                                        className={cn(
                                            'mt-8 space-y-3.5 border-t border-line pt-8 text-[15px] min-[106.25rem]:mt-7 min-[106.25rem]:border-t-0 min-[106.25rem]:border-l min-[106.25rem]:pt-1 min-[106.25rem]:pl-10',
                                            plan.highlighted &&
                                                'min-[106.25rem]:space-y-6',
                                        )}
                                    >
                                        {plan.includes.map((item) => (
                                            <li
                                                key={item}
                                                className="flex gap-3"
                                            >
                                                <CheckIcon
                                                    className="mt-0.5 size-[18px] shrink-0 text-gold-ink"
                                                    aria-hidden="true"
                                                />
                                                {item}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </article>
                        );
                    })}
                </Reveal>
            </Container>
        </section>
    );
}
