import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { BalanceEffects } from '@/components/leave/balance-effects';
import { Note } from '@/components/leave/note';
import { textareaClass } from '@/components/leave/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatShortDate, formatWeekday } from '@/lib/dates';
import type { BalanceEffect } from '@/lib/leave';
import { formatLeaveDays } from '@/lib/leave';
import { index, preview, store } from '@/routes/portal/leave';

type LeaveType = {
    id: number;
    name: string;
    is_paid: boolean;
    basis: 'yearly' | 'event' | 'none';
    days: number;
    counts_calendar_days: boolean;
};

type Props = {
    leaveTypes: LeaveType[];
    today: string;
};

type Preview = {
    days: number | null;
    skipped: { date: string; reason: string }[];
    note: string | null;
    errors: Record<string, string>;
    over_limit: string[];
    balances: BalanceEffect[];
};

const WHOLE = 'whole';

const typeHint = (type: LeaveType): string =>
    [
        type.is_paid ? 'Paid.' : 'Unpaid.',
        type.basis === 'event' && `${formatLeaveDays(type.days)} each time.`,
        type.counts_calendar_days
            ? 'Counts every calendar day.'
            : 'Counts work days only.',
    ]
        .filter(Boolean)
        .join(' ');

export default function PortalFileLeave({ leaveTypes, today }: Props) {
    const form = useForm({
        leave_type_id: '',
        start_date: today,
        end_date: today,
        half_day: '',
        reason: '',
        attachment: null as File | null,
    });
    const { data, errors, processing } = form;

    /** Changes fields, and drops what the last save said about them. */
    const change = (changes: Partial<typeof data>) => {
        form.clearErrors(...(Object.keys(changes) as (keyof typeof data)[]));
        form.setData((current) => ({ ...current, ...changes }));
    };
    const [checked, setChecked] = useState<{
        query: string;
        result: Preview | null;
    } | null>(null);

    const isOneDay = data.start_date === data.end_date;
    const isReady =
        data.leave_type_id !== '' &&
        data.start_date !== '' &&
        data.end_date >= data.start_date;
    const query = isReady
        ? preview.url({
              query: {
                  leave_type_id: data.leave_type_id,
                  start_date: data.start_date,
                  end_date: data.end_date,
                  half_day: isOneDay ? data.half_day : '',
              },
          })
        : null;

    useEffect(() => {
        if (query === null) {
            return;
        }

        const abort = new AbortController();
        const timer = setTimeout(() => {
            fetch(query, {
                headers: { Accept: 'application/json' },
                signal: abort.signal,
            })
                .then(async (response) => {
                    const result = response.ok
                        ? ((await response.json()) as Preview)
                        : null;

                    setChecked({ query, result });
                })
                .catch(() => {
                    if (!abort.signal.aborted) {
                        setChecked({ query, result: null });
                    }
                });
        }, 250);

        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [query]);

    const type = leaveTypes.find(({ id }) => String(id) === data.leave_type_id);
    const isCurrent = checked !== null && checked.query === query;
    const found = isCurrent ? checked.result : null;
    const unpaid = leaveTypes.find(({ basis }) => basis === 'none');
    const errorOf = (field: keyof typeof data) =>
        errors[field] ?? found?.errors[field];

    form.transform((values) => ({
        ...values,
        half_day: values.start_date === values.end_date ? values.half_day : '',
    }));

    if (leaveTypes.length === 0) {
        return (
            <>
                <Head title="File leave" />
                <Page title="File leave">
                    <EmptyState title="No leave types yet">
                        Your company has not set up leave. Ask your HR contact.
                    </EmptyState>
                </Page>
            </>
        );
    }

    return (
        <>
            <Head title="File leave" />
            <Page title="File leave">
                <form
                    noValidate
                    className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_26rem]"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const element = event.currentTarget;

                        form.post(store.url(), {
                            forceFormData: true,
                            onError: () => focusFirstError(element),
                        });
                    }}
                >
                    <div className="grid gap-5 rounded-lg border bg-card p-5 sm:grid-cols-2">
                        <Field
                            id="leave_type_id"
                            label="Leave type"
                            error={errorOf('leave_type_id')}
                            hint={type && typeHint(type)}
                            className="sm:col-span-2"
                        >
                            {(control) => (
                                <SelectInput
                                    {...control}
                                    value={data.leave_type_id}
                                    onValueChange={(value) =>
                                        change({ leave_type_id: value })
                                    }
                                    options={leaveTypes.map(({ id, name }) => ({
                                        value: String(id),
                                        label: name,
                                    }))}
                                />
                            )}
                        </Field>
                        <Field
                            id="start_date"
                            label="First day"
                            error={errorOf('start_date')}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="date"
                                    required
                                    value={data.start_date}
                                    onChange={({ target: { value } }) =>
                                        change({
                                            start_date: value,
                                            // Keep one-day leave on one day.
                                            end_date:
                                                isOneDay ||
                                                data.end_date < value
                                                    ? value
                                                    : data.end_date,
                                        })
                                    }
                                />
                            )}
                        </Field>
                        <Field
                            id="end_date"
                            label="Last day"
                            error={errorOf('end_date')}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="date"
                                    required
                                    min={data.start_date}
                                    value={data.end_date}
                                    onChange={(event) =>
                                        change({ end_date: event.target.value })
                                    }
                                />
                            )}
                        </Field>
                        {isOneDay && (
                            <Field
                                id="half_day"
                                label="Length"
                                error={errorOf('half_day')}
                            >
                                {(control) => (
                                    <SelectInput
                                        {...control}
                                        value={data.half_day || WHOLE}
                                        onValueChange={(value) =>
                                            change({
                                                half_day:
                                                    value === WHOLE
                                                        ? ''
                                                        : value,
                                            })
                                        }
                                        options={[
                                            {
                                                value: WHOLE,
                                                label: 'Whole day',
                                            },
                                            {
                                                value: 'morning',
                                                label: 'Half day, morning',
                                            },
                                            {
                                                value: 'afternoon',
                                                label: 'Half day, afternoon',
                                            },
                                        ]}
                                    />
                                )}
                            </Field>
                        )}
                        <Field
                            id="attachment"
                            label="Attachment"
                            optional
                            error={errorOf('attachment')}
                            hint="For example a medical certificate. PDF, JPG, PNG or WebP, up to 1.5 MB."
                            className={isOneDay ? undefined : 'sm:col-span-2'}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                                    onChange={(event) =>
                                        change({
                                            attachment:
                                                event.target.files?.[0] ?? null,
                                        })
                                    }
                                />
                            )}
                        </Field>
                        <Field
                            id="reason"
                            label="Reason"
                            optional
                            error={errorOf('reason')}
                            hint="Only you and the people who approve leave can read this."
                            className="sm:col-span-2"
                        >
                            {(control) => (
                                <textarea
                                    {...control}
                                    rows={3}
                                    maxLength={1000}
                                    value={data.reason}
                                    onChange={(event) =>
                                        change({ reason: event.target.value })
                                    }
                                    className={textareaClass}
                                />
                            )}
                        </Field>
                    </div>

                    <div className="grid gap-5 rounded-lg border bg-card p-5">
                        <div aria-live="polite" className="grid gap-4 text-sm">
                            {!isReady && (
                                <p className="text-muted-foreground">
                                    Choose the leave type and dates to see the
                                    days it uses.
                                </p>
                            )}
                            {isReady && !isCurrent && (
                                <p className="flex items-center gap-2 text-muted-foreground">
                                    <Spinner /> Counting the days
                                </p>
                            )}
                            {isCurrent && found === null && (
                                <p>
                                    The days could not be counted. Check the
                                    dates, or try again.
                                </p>
                            )}
                            {found && (
                                <PreviewResult
                                    found={found}
                                    unpaid={
                                        unpaid &&
                                        String(unpaid.id) !== data.leave_type_id
                                            ? unpaid.name
                                            : null
                                    }
                                />
                            )}
                        </div>
                        <div className="flex flex-wrap justify-end gap-2 border-t pt-5">
                            <Button asChild variant="outline">
                                <Link href={index()}>Cancel</Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                File leave
                            </Button>
                        </div>
                    </div>
                </form>
            </Page>
        </>
    );
}

function PreviewResult({
    found,
    unpaid,
}: {
    found: Preview;
    unpaid: string | null;
}) {
    return (
        <>
            {found.days !== null && (
                <p className="text-2xl font-semibold tabular-nums">
                    {formatLeaveDays(found.days)}
                </p>
            )}
            {found.skipped.length > 0 && (
                <div>
                    <p className="text-muted-foreground">Not counted</p>
                    <ul className="mt-1 grid max-h-48 gap-1 overflow-y-auto">
                        {found.skipped.map(({ date, reason }) => (
                            <li
                                key={date}
                                className="flex justify-between gap-4"
                            >
                                <span className="tabular-nums">
                                    {formatWeekday(date).slice(0, 3)}{' '}
                                    {formatShortDate(date)}
                                </span>
                                <span className="text-right text-muted-foreground">
                                    {reason}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {found.note && (
                <p className="text-muted-foreground">{found.note}</p>
            )}
            <BalanceEffects balances={found.balances} />
            {found.over_limit.length > 0 && (
                <Note>
                    {found.over_limit.join(' ')}
                    {unpaid
                        ? ` You can shorten it and file the rest as ${unpaid}, or file it and let your company decide.`
                        : ' You can still file it, and your company decides.'}
                </Note>
            )}
        </>
    );
}
