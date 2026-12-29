import { Head, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import PayrollScheduleController from '@/actions/App/Http/Controllers/Company/PayrollScheduleController';
import { CheckboxField, Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { MovedPayday } from '@/components/moved-payday';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    formatRange,
    formatShortDate,
    formatWeekday,
    WEEKDAYS,
} from '@/lib/dates';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/company/payroll-schedule';
import type { PayPeriod, SelectOption } from '@/types';

type Schedule = {
    frequency: 'semi_monthly' | 'monthly' | 'weekly';
    first_cutoff_day: number;
    first_pay_day: number;
    second_cutoff_day: number;
    second_pay_day: number;
    cutoff_weekday: number;
    pay_weekday: number;
    move_payday_earlier: boolean;
};

type DayField = Exclude<keyof Schedule, 'frequency' | 'move_payday_earlier'>;

type Props = {
    schedule: Schedule;
    isSaved: boolean;
    periods: PayPeriod[];
};

const PREVIEW_DELAY = 250;

const FREQUENCIES: SelectOption[] = [
    { value: 'semi_monthly', label: 'Twice a month' },
    { value: 'monthly', label: 'Once a month' },
    { value: 'weekly', label: 'Every week' },
];

const ordinal = (day: number): string => {
    const suffix =
        day % 10 === 1 && day !== 11
            ? 'st'
            : day % 10 === 2 && day !== 12
              ? 'nd'
              : day % 10 === 3 && day !== 13
                ? 'rd'
                : 'th';

    return `${day}${suffix}`;
};

const DAYS: SelectOption[] = Array.from({ length: 31 }, (_, index) => ({
    value: String(index + 1),
    label: index === 30 ? 'Last day of the month' : ordinal(index + 1),
}));

const WEEKDAY_OPTIONS: SelectOption[] = WEEKDAYS.map(({ value, long }) => ({
    value: String(value),
    label: long,
}));

const xsrfToken = (): string =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length) ?? '',
    );

export default function PayrollSchedule({ schedule, isSaved, periods }: Props) {
    const form = useForm<Schedule>(schedule);
    const { data, errors, processing } = form;
    // The server works out the preview, so it always matches what gets saved.
    const [preview, setPreview] = useState<{
        periods: PayPeriod[];
        state: 'ready' | 'loading' | 'invalid' | 'failed';
    }>({ periods, state: 'ready' });
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
    const request = useRef<AbortController>(undefined);

    useEffect(
        () => () => {
            clearTimeout(timer.current);
            request.current?.abort();
        },
        [],
    );

    const loadPreview = async (next: Schedule) => {
        request.current?.abort();
        const controller = new AbortController();
        request.current = controller;

        try {
            const response = await fetch(
                PayrollScheduleController.preview.url(),
                {
                    method: 'POST',
                    signal: controller.signal,
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: JSON.stringify(next),
                },
            );

            if (response.status === 422) {
                const body = (await response.json()) as {
                    errors: Partial<Record<keyof Schedule, string[]>>;
                };

                for (const [field, messages] of Object.entries(body.errors)) {
                    form.setError(field as keyof Schedule, messages[0]);
                }
                setPreview({ periods: [], state: 'invalid' });

                return;
            }

            if (!response.ok) {
                throw new Error(`Preview failed with ${response.status}`);
            }

            const body = (await response.json()) as { periods: PayPeriod[] };
            setPreview({ periods: body.periods, state: 'ready' });
        } catch {
            if (!controller.signal.aborted) {
                setPreview({ periods: [], state: 'failed' });
            }
        }
    };

    const change = (changes: Partial<Schedule>) => {
        const next = { ...data, ...changes };

        form.setData(next);
        form.clearErrors();
        setPreview((current) => ({ ...current, state: 'loading' }));
        clearTimeout(timer.current);
        timer.current = setTimeout(() => void loadPreview(next), PREVIEW_DELAY);
    };

    const daySelect = (field: DayField, label: string) => (
        <Field id={field} label={label} error={errors[field]}>
            {(control) => (
                <SelectInput
                    {...control}
                    value={String(data[field])}
                    onValueChange={(value) =>
                        change({ [field]: Number(value) })
                    }
                    options={field.endsWith('weekday') ? WEEKDAY_OPTIONS : DAYS}
                />
            )}
        </Field>
    );

    return (
        <>
            <Head title="Payroll Schedule" />
            <Page
                title="Payroll Schedule"
                description={
                    isSaved
                        ? undefined
                        : 'These are common settings: cut-offs and paydays on the 15th and the last day. Change what differs, then save.'
                }
            >
                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
                    <form
                        noValidate
                        className="grid gap-6 rounded-lg border bg-card p-5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const element = event.currentTarget;

                            form.submit(PayrollScheduleController.update(), {
                                preserveScroll: true,
                                onError: () => focusFirstError(element),
                            });
                        }}
                    >
                        <Field
                            id="frequency"
                            label="How often you pay"
                            error={errors.frequency}
                            className="sm:max-w-64"
                        >
                            {(control) => (
                                <SelectInput
                                    {...control}
                                    value={data.frequency}
                                    onValueChange={(value) =>
                                        change({
                                            frequency:
                                                value as Schedule['frequency'],
                                        })
                                    }
                                    options={FREQUENCIES}
                                />
                            )}
                        </Field>

                        {data.frequency === 'weekly' ? (
                            <div className="grid gap-5 sm:grid-cols-2">
                                {daySelect('cutoff_weekday', 'Week ends on')}
                                {daySelect('pay_weekday', 'Payday')}
                            </div>
                        ) : (
                            <>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    {daySelect(
                                        'first_cutoff_day',
                                        data.frequency === 'monthly'
                                            ? 'Cut-off'
                                            : 'First cut-off',
                                    )}
                                    {daySelect(
                                        'first_pay_day',
                                        data.frequency === 'monthly'
                                            ? 'Payday'
                                            : 'First payday',
                                    )}
                                    {data.frequency === 'semi_monthly' && (
                                        <>
                                            {daySelect(
                                                'second_cutoff_day',
                                                'Second cut-off',
                                            )}
                                            {daySelect(
                                                'second_pay_day',
                                                'Second payday',
                                            )}
                                        </>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    A payday earlier in the month than its
                                    cut-off falls in the next month. In shorter
                                    months, the 29th and 30th become the last
                                    day.
                                </p>
                            </>
                        )}

                        <CheckboxField
                            id="move_payday_earlier"
                            label="Pay earlier when payday is not a working day"
                            hint="Moves a payday on a Saturday, Sunday or non-working holiday to the working day before it."
                            checked={data.move_payday_earlier}
                            onCheckedChange={(checked) =>
                                change({ move_payday_earlier: checked })
                            }
                        />

                        <div>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                Save schedule
                            </Button>
                        </div>
                    </form>

                    <section
                        aria-label="Next pay periods"
                        aria-busy={preview.state === 'loading'}
                        className="min-w-0 rounded-lg border bg-card"
                    >
                        <h2 className="border-b px-5 py-3 font-medium">
                            Next pay periods
                        </h2>
                        {preview.state === 'invalid' ||
                        preview.state === 'failed' ? (
                            <p className="px-5 py-4 text-sm text-muted-foreground">
                                {preview.state === 'invalid'
                                    ? 'Fix the marked fields to see the pay periods.'
                                    : 'The preview did not load. Change a field to try again.'}
                            </p>
                        ) : (
                            <table
                                className={cn(
                                    'w-full text-sm transition-opacity',
                                    preview.state === 'loading' && 'opacity-50',
                                )}
                            >
                                <thead>
                                    <tr className="border-b text-left text-muted-foreground">
                                        <th className="px-5 py-2.5 font-medium">
                                            Cut-off period
                                        </th>
                                        <th className="px-5 py-2.5 font-medium">
                                            Payday
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {preview.periods.map((period) => (
                                        <tr
                                            key={period.end}
                                            className="align-top"
                                        >
                                            <td className="px-5 py-2.5">
                                                {formatRange(
                                                    period.start,
                                                    period.end,
                                                )}
                                            </td>
                                            <td className="px-5 py-2.5">
                                                {formatWeekday(period.payday)},{' '}
                                                {formatShortDate(period.payday)}
                                                {period.movedFor && (
                                                    <span className="block text-muted-foreground">
                                                        <MovedPayday
                                                            period={period}
                                                        />
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </section>
                </div>
            </Page>
        </>
    );
}

PayrollSchedule.layout = {
    breadcrumbs: [{ title: 'Payroll Schedule', href: edit() }],
};
