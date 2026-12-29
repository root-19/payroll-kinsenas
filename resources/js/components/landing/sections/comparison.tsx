import { CheckIcon, XIcon } from 'lucide-react';
import { comparison } from '@/content/landing/marketing';
import { Reveal } from '../reveal';
import { Container, SectionHeading } from '../section';

export function Comparison() {
    return (
        <section id="solutions" aria-labelledby="solutions-heading">
            <Container className="grid gap-14 py-24 sm:py-32 xl:grid-cols-[1fr_2.2fr] xl:gap-20">
                <div>
                    <SectionHeading
                        id="solutions-heading"
                        title="Why choose Kinsena over manual payroll"
                    />
                    <p className="mt-6 max-w-[58ch] text-lg leading-relaxed text-ink-soft 2xl:text-xl 2xl:leading-relaxed">
                        Manual payroll means rebuilding the same sheet every
                        cut-off. Kinsena keeps hours, leave, contribution rates
                        and payslips in one run.
                    </p>
                </div>
                <Reveal>
                    <table className="w-full table-fixed border-separate border-spacing-0 text-left">
                        <caption className="sr-only">
                            Traditional payroll compared with Kinsena
                        </caption>
                        <thead>
                            <tr className="text-base sm:text-xl">
                                <th
                                    scope="col"
                                    className="px-1 pt-7 pb-5 align-bottom font-medium text-ink-soft sm:px-8"
                                >
                                    Traditional Payroll
                                </th>
                                <th
                                    scope="col"
                                    className="rounded-t-3xl border-x border-t border-gold-ink/60 bg-panel px-4 pt-7 pb-5 align-bottom font-semibold sm:px-10"
                                >
                                    Kinsena
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {comparison.map((row, index) => (
                                <tr key={row.kinsena}>
                                    <td className="border-t border-line py-6 pr-3 align-top sm:px-8 sm:py-7">
                                        <span className="flex gap-2.5 sm:gap-4">
                                            <XIcon
                                                className="mt-1 size-5 shrink-0 text-ink-soft sm:size-6"
                                                aria-hidden="true"
                                            />
                                            <span>
                                                <span className="block text-lg font-medium tracking-[-0.025em] text-ink-soft sm:text-2xl">
                                                    {row.traditional}
                                                </span>
                                                <span className="mt-1 block text-sm text-ink-soft sm:text-base">
                                                    {row.traditionalDetail}
                                                </span>
                                            </span>
                                        </span>
                                    </td>
                                    <td
                                        className={`border-x border-t border-x-gold-ink/60 bg-panel px-4 py-6 align-top sm:px-10 sm:py-7 ${index === comparison.length - 1 ? 'rounded-b-3xl border-b border-b-gold-ink/60' : ''}`}
                                    >
                                        <span className="flex gap-2.5 sm:gap-4">
                                            <CheckIcon
                                                className="mt-1 size-5 shrink-0 text-gold-ink sm:size-6"
                                                strokeWidth={2.5}
                                                aria-hidden="true"
                                            />
                                            <span>
                                                <span className="block text-lg font-semibold tracking-[-0.025em] sm:text-2xl">
                                                    {row.kinsena}
                                                </span>
                                                <span className="mt-1 block text-sm text-ink-soft sm:text-base">
                                                    {row.kinsenaDetail}
                                                </span>
                                            </span>
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Reveal>
            </Container>
        </section>
    );
}
