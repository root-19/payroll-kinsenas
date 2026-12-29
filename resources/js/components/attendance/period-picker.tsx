import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { SelectInput } from '@/components/data/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRange } from '@/lib/dates';
import type { ReportCutoff, ReportPeriod } from '@/types';

const CUSTOM = 'custom';

const keyOf = ({ start, end }: ReportCutoff) => `${start}_${end}`;

/** Picks one of the offered periods, or any dates. */
export function PeriodPicker({
    period,
    cutoffs,
    label = 'Cut-off',
    canChooseDates = true,
}: {
    period: ReportPeriod;
    cutoffs: ReportCutoff[];
    /** Name of the list of periods, for screen readers. */
    label?: string;
    /** Off when only the listed periods make sense, such as whole months. */
    canChooseDates?: boolean;
}) {
    const [path, queryString = ''] = usePage().url.split('?');
    const [from, setFrom] = useState(period.start);
    const [to, setTo] = useState(period.end);

    const show = (start: string, end: string) => {
        setFrom(start);
        setTo(end);

        const query: Record<string, string> = Object.fromEntries(
            new URLSearchParams(queryString),
        );
        delete query.page;

        router.get(
            path,
            { ...query, from: start, to: end },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const current = cutoffs.find(
        ({ start, end }) => start === period.start && end === period.end,
    );

    return (
        <form
            noValidate
            className="grid gap-1.5"
            onSubmit={(event) => {
                event.preventDefault();
                show(from, to);
            }}
        >
            <div className="flex flex-wrap items-center gap-2">
                {cutoffs.length > 0 && (
                    <SelectInput
                        aria-label={label}
                        className="w-auto min-w-52 max-sm:w-full"
                        value={current ? keyOf(current) : CUSTOM}
                        onValueChange={(value) => {
                            const chosen = cutoffs.find(
                                (cutoff) => keyOf(cutoff) === value,
                            );

                            if (chosen) {
                                show(chosen.start, chosen.end);
                            }
                        }}
                        options={[
                            ...cutoffs.map((cutoff, index) => ({
                                value: keyOf(cutoff),
                                label:
                                    cutoff.label ??
                                    `${formatRange(cutoff.start, cutoff.end)}${index === 0 ? ' (current)' : ''}`,
                            })),
                            ...(current
                                ? []
                                : [
                                      {
                                          value: CUSTOM,
                                          label: canChooseDates
                                              ? 'Other dates'
                                              : formatRange(
                                                    period.start,
                                                    period.end,
                                                ),
                                      },
                                  ]),
                        ]}
                    />
                )}
                {canChooseDates && (
                    <>
                        <Input
                            type="date"
                            aria-label="First day"
                            className="w-40 max-sm:flex-1"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                        />
                        <span className="text-sm text-muted-foreground">
                            to
                        </span>
                        <Input
                            type="date"
                            aria-label="Last day"
                            className="w-40 max-sm:flex-1"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={
                                from === period.start && to === period.end
                            }
                        >
                            Show
                        </Button>
                    </>
                )}
            </div>
            <InputError
                role="alert"
                message={
                    period.error
                        ? `${period.error} Showing ${formatRange(period.start, period.end)} instead.`
                        : undefined
                }
            />
        </form>
    );
}
