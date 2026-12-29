import { useId, useState } from 'react';
import { Slider } from '@/components/ui/slider';
import { complianceFeatures } from '@/content/landing/features';
import { formatNumber, formatPeso, formatPesoWhole } from '@/lib/format';
import { computePayroll } from '@/lib/ph-payroll';
import { cn } from '@/lib/utils';
import { FeatureList } from './feature-list';

const MIN = 10_000;
const MAX = 200_000;
const INPUT_MAX = 2_000_000;

/** Live monthly estimate. All figures come from computePayroll. */
export function SalaryCalculator() {
    const [salary, setSalary] = useState(45_000);
    const inputId = useId();
    const pay = computePayroll(salary);

    const deductions = [
        {
            label: 'SSS',
            note: '5% of monthly salary credit',
            value: pay.sss,
            tone: 'bg-ink/75',
        },
        {
            label: 'PhilHealth',
            note: 'Half of the 5% premium',
            value: pay.philHealth,
            tone: 'bg-ink/50',
        },
        {
            label: 'Pag-IBIG',
            note: '2%, up to ₱10,000 of pay',
            value: pay.pagIbig,
            tone: 'bg-ink/35',
        },
        {
            label: 'Withholding tax',
            note: 'BIR monthly table',
            value: pay.withholdingTax,
            tone: 'bg-ink/20',
        },
    ];

    const handleInput = (raw: string) => {
        const digits = raw.replace(/\D/g, '');
        setSalary(Math.min(Number(digits), INPUT_MAX));
    };

    return (
        <div className="grid rounded-3xl border border-line bg-panel shadow-soft lg:grid-cols-2 min-[87.5rem]:grid-cols-[1.05fr_1.05fr_1fr]">
            <div className="flex flex-col p-6 sm:p-10">
                <label htmlFor={inputId} className="text-[15px] font-semibold">
                    Monthly basic salary
                </label>
                <div className="mt-3 flex items-baseline border-b border-line pb-2 transition-colors focus-within:border-gold-ink">
                    <span
                        aria-hidden="true"
                        className="text-3xl font-medium text-ink-soft sm:text-4xl"
                    >
                        ₱
                    </span>
                    <input
                        id={inputId}
                        inputMode="numeric"
                        autoComplete="off"
                        value={salary === 0 ? '' : formatNumber(salary)}
                        placeholder="0"
                        onFocus={(event) => event.target.select()}
                        onChange={(event) => handleInput(event.target.value)}
                        className="w-full min-w-0 bg-transparent pl-2 text-4xl font-medium tracking-[-0.04em] outline-none placeholder:text-ink-soft sm:text-5xl"
                    />
                </div>
                <Slider
                    className="mt-9 **:data-[slot=slider-track]:bg-track"
                    min={MIN}
                    max={MAX}
                    step={500}
                    value={[Math.min(Math.max(salary, MIN), MAX)]}
                    onValueChange={([next]) => setSalary(next)}
                    thumbProps={{
                        'aria-label': 'Monthly basic salary',
                        'aria-valuetext': formatPesoWhole(salary),
                        className:
                            'size-7 border-[3px] border-gold bg-canvas cursor-grab active:cursor-grabbing',
                    }}
                />
                <div className="mt-3 flex justify-between text-[13px] text-ink-soft tabular-nums">
                    <span>{formatPesoWhole(MIN)}</span>
                    <span>{formatPesoWhole(MAX)}</span>
                </div>

                <div className="mt-10 lg:mt-auto lg:pt-12">
                    <p className="text-[15px] text-ink-soft">
                        Estimated take-home pay
                    </p>
                    <output
                        htmlFor={inputId}
                        className="mt-1 block text-[2.5rem] leading-none font-medium tracking-[-0.045em] text-gold-ink sm:text-6xl min-[87.5rem]:text-[clamp(3rem,3.6vw,4.5rem)]"
                    >
                        {formatPeso(pay.net)}
                    </output>
                    <p className="mt-3 text-sm text-ink-soft">
                        About {formatPeso(pay.net / 2)} per cut-off
                    </p>
                    <div className="mt-8 flex h-3 gap-0.5" aria-hidden="true">
                        <span
                            className="rounded-l-full gold-mark"
                            style={{ flex: `${pay.net} 0 0%` }}
                        />
                        {deductions
                            .filter(({ value }) => value > 0)
                            .map(({ label, value, tone }) => (
                                <span
                                    key={label}
                                    className={cn('last:rounded-r-full', tone)}
                                    style={{ flex: `${value} 0 0%` }}
                                />
                            ))}
                    </div>
                </div>
            </div>

            <div className="border-t border-line p-6 sm:p-10 lg:border-t-0 lg:border-l">
                <dl className="text-[15px]">
                    <div className="flex justify-between gap-4 pb-4 font-semibold">
                        <dt>Gross pay</dt>
                        <dd className="tabular-nums">
                            {formatPeso(pay.gross)}
                        </dd>
                    </div>
                    {deductions.map(({ label, note, value, tone }) => (
                        <div
                            key={label}
                            className="flex items-center justify-between gap-4 border-t border-line py-3.5"
                        >
                            <dt className="flex items-start gap-3">
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'mt-1.5 size-2.5 shrink-0 rounded-[3px]',
                                        tone,
                                    )}
                                />
                                <span>
                                    {label}
                                    <span className="block text-[13px] text-ink-soft">
                                        {note}
                                    </span>
                                </span>
                            </dt>
                            <dd className="tabular-nums">
                                −{formatPeso(value)}
                            </dd>
                        </div>
                    ))}
                    <div className="flex items-center justify-between gap-4 border-t border-ink/40 py-4 font-semibold">
                        <dt className="flex items-center gap-3">
                            <span
                                aria-hidden="true"
                                className="size-2.5 rounded-[3px] bg-mark"
                            />
                            Net pay
                        </dt>
                        <dd className="tabular-nums">{formatPeso(pay.net)}</dd>
                    </div>
                </dl>
                <p className="mt-4 text-[13px] leading-relaxed text-ink-soft">
                    An estimate of the employee share, using rates checked in
                    December 2026. It leaves out overtime, 13th month pay,
                    non-taxable benefits and loans.
                </p>
            </div>
            <div className="border-t border-line p-6 sm:p-10 lg:col-span-2 min-[87.5rem]:col-span-1 min-[87.5rem]:border-t-0 min-[87.5rem]:border-l">
                <FeatureList
                    items={complianceFeatures}
                    className="h-full sm:grid-cols-2 lg:max-[87.49rem]:grid-cols-3 min-[87.5rem]:grid-cols-1"
                />
            </div>
        </div>
    );
}
