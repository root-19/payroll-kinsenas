import { AnimatePresence, m } from 'framer-motion';
import type { KeyboardEvent } from 'react';
import { useId, useRef, useState } from 'react';
import { aiFeatures } from '@/content/landing/ai';
import { cn } from '@/lib/utils';
import { KinsenaMark } from '../logo';
import { Reveal } from '../reveal';
import { Container, SectionHeading } from '../section';

export function AiFeatures() {
    const [selected, setSelected] = useState(0);
    const tabs = useRef<(HTMLButtonElement | null)[]>([]);
    const baseId = useId();
    const current = aiFeatures[selected];

    const handleKeyDown = (event: KeyboardEvent) => {
        const last = aiFeatures.length - 1;
        const next = {
            ArrowDown: selected === last ? 0 : selected + 1,
            ArrowUp: selected === 0 ? last : selected - 1,
            Home: 0,
            End: last,
        }[event.key];

        if (next !== undefined) {
            event.preventDefault();
            setSelected(next);
            tabs.current[next]?.focus();
        }
    };

    return (
        <section
            id="ai"
            aria-labelledby="ai-heading"
            className="border-y border-line bg-panel"
        >
            <Container className="py-24 sm:py-32">
                <SectionHeading
                    id="ai-heading"
                    title="Ask about payroll and see the figures"
                >
                    AI-powered HR for explaining payslips, estimating salary
                    costs and checking records. A person still reviews and
                    approves every run.
                </SectionHeading>
                <Reveal className="mt-14 grid gap-8 lg:grid-cols-[1fr_1.2fr] lg:gap-14 xl:grid-cols-[1fr_1.7fr]">
                    <div
                        role="tablist"
                        aria-label="AI features"
                        aria-orientation="vertical"
                        onKeyDown={handleKeyDown}
                    >
                        {aiFeatures.map(
                            ({ id, icon: Icon, name, detail }, index) => {
                                const active = index === selected;

                                return (
                                    <button
                                        key={id}
                                        ref={(node) => {
                                            tabs.current[index] = node;
                                        }}
                                        type="button"
                                        role="tab"
                                        id={`${baseId}-${id}`}
                                        aria-selected={active}
                                        aria-controls={`${baseId}-panel`}
                                        tabIndex={active ? 0 : -1}
                                        onClick={() => setSelected(index)}
                                        className={cn(
                                            'flex w-full gap-4 border-l-2 px-5 py-4 text-left transition-colors',
                                            active
                                                ? 'border-mark bg-ink/5'
                                                : 'border-line hover:border-ink/40',
                                        )}
                                    >
                                        <Icon
                                            className={cn(
                                                'mt-0.5 size-5 shrink-0 transition-colors',
                                                active
                                                    ? 'text-gold-ink'
                                                    : 'text-ink-soft',
                                            )}
                                            strokeWidth={1.75}
                                            aria-hidden="true"
                                        />
                                        <span>
                                            <span className="block font-semibold tracking-[-0.01em]">
                                                {name}
                                            </span>
                                            <span className="mt-0.5 block text-[15px] text-ink-soft max-lg:hidden">
                                                {detail}
                                            </span>
                                        </span>
                                    </button>
                                );
                            },
                        )}
                    </div>

                    <div
                        role="tabpanel"
                        id={`${baseId}-panel`}
                        aria-labelledby={`${baseId}-${current.id}`}
                        tabIndex={0}
                        className="flex min-h-[27rem] flex-col rounded-3xl border border-line bg-canvas p-5 shadow-soft sm:p-8 2xl:p-12 2xl:text-lg"
                    >
                        <AnimatePresence mode="wait" initial={false}>
                            <m.div
                                key={current.id}
                                initial={{ opacity: 0, y: 10 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: 0.22 }}
                                className="flex flex-1 flex-col"
                            >
                                <p className="mb-5 text-[15px] text-ink-soft lg:hidden">
                                    {current.detail}
                                </p>
                                <p className="ml-auto max-w-[85%] rounded-2xl rounded-br-md bg-ink/10 px-5 py-3.5">
                                    {current.prompt}
                                </p>
                                <div className="mt-8 flex gap-3.5 sm:gap-4">
                                    <KinsenaMark className="mt-0.5 size-7 shrink-0" />
                                    <div className="min-w-0 flex-1">
                                        <p className="max-w-[62ch] text-[17px] leading-relaxed 2xl:text-xl 2xl:leading-relaxed">
                                            {current.answer}
                                        </p>
                                        <dl className="mt-6">
                                            {current.lines.map(
                                                ({ label, value }) => (
                                                    <div
                                                        key={label}
                                                        className="flex justify-between gap-4 border-t border-line py-3"
                                                    >
                                                        <dt className="text-ink-soft">
                                                            {label}
                                                        </dt>
                                                        <dd className="font-semibold tabular-nums">
                                                            {value}
                                                        </dd>
                                                    </div>
                                                ),
                                            )}
                                        </dl>
                                    </div>
                                </div>
                                <p className="mt-auto pt-8 text-[13px] text-ink-soft">
                                    Illustration using sample data
                                </p>
                            </m.div>
                        </AnimatePresence>
                    </div>
                </Reveal>
            </Container>
        </section>
    );
}
