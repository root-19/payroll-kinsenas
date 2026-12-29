import { Head, Link, useForm } from '@inertiajs/react';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatRange, formatShortDate, formatWeekday } from '@/lib/dates';
import { edit as scheduleRoute } from '@/routes/company/payroll-schedule';
import { index as employeesRoute } from '@/routes/employees';
import { create, index, show, store } from '@/routes/payroll/runs';

type Period = {
    start: string;
    end: string;
    payday: string;
    run_id: number | null;
};

type Props = {
    hasSchedule: boolean;
    periods: Period[];
    thirteenthPayday: string;
    thirteenthYears: number[];
    headcount: number;
};

export default function NewPayroll({
    hasSchedule,
    periods,
    thirteenthPayday,
    thirteenthYears,
    headcount,
}: Props) {
    return (
        <>
            <Head title="New payroll" />
            <Page
                title="New payroll"
                description="Creates a draft you can check and change. Nobody is paid until you approve it."
            >
                {!hasSchedule ? (
                    <EmptyState
                        title="Set your payroll schedule first"
                        actions={
                            <Button asChild>
                                <Link href={scheduleRoute()}>
                                    Open Payroll Schedule
                                </Link>
                            </Button>
                        }
                    >
                        The cut-off periods and paydays come from it.
                    </EmptyState>
                ) : headcount === 0 ? (
                    <EmptyState
                        title="Add your employees first"
                        actions={
                            <Button asChild>
                                <Link href={employeesRoute()}>
                                    Open Employees
                                </Link>
                            </Button>
                        }
                    >
                        A payroll needs at least one person to pay.
                    </EmptyState>
                ) : (
                    <NewPayrollForm
                        {...{ periods, thirteenthPayday, thirteenthYears }}
                    />
                )}
            </Page>
        </>
    );
}

function NewPayrollForm({
    periods,
    thirteenthPayday,
    thirteenthYears,
}: Pick<Props, 'periods' | 'thirteenthPayday' | 'thirteenthYears'>) {
    // The current cut-off, or the latest one without a payroll.
    const preset = periods.find(({ run_id }) => run_id === null);
    const form = useForm({
        type: 'regular',
        period: preset?.start ?? '',
        payday: preset?.payday ?? '',
    });
    const { data, errors } = form;
    const isRegular = data.type === 'regular';
    const selected = periods.find(({ start }) => start === data.period);
    const taken = isRegular ? selected?.run_id : null;
    const year = Number(data.payday.slice(0, 4));

    return (
        <form
            noValidate
            className="grid items-start gap-6 rounded-lg border bg-card p-4 sm:p-6 lg:grid-cols-2 xl:grid-cols-3"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;
                form.submit(store(), {
                    onError: () => focusFirstError(element),
                });
            }}
        >
            <Field id="type" label="What are you paying?" error={errors.type}>
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.type}
                        onValueChange={(type) =>
                            form.setData({
                                ...data,
                                type,
                                payday:
                                    type === 'regular'
                                        ? (selected?.payday ?? '')
                                        : thirteenthPayday,
                            })
                        }
                        options={[
                            { value: 'regular', label: 'Regular payroll' },
                            {
                                value: 'thirteenth_month',
                                label: '13th month pay',
                            },
                        ]}
                    />
                )}
            </Field>
            {isRegular && (
                <Field
                    id="period"
                    label="Cut-off period"
                    error={errors.period}
                    hint={
                        taken ? (
                            <>
                                This period already has a payroll.{' '}
                                <Link
                                    href={show(taken)}
                                    className="text-foreground underline underline-offset-4"
                                >
                                    Open it
                                </Link>
                            </>
                        ) : (
                            'From your payroll schedule.'
                        )
                    }
                >
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={data.period}
                            onValueChange={(start) =>
                                form.setData({
                                    ...data,
                                    period: start,
                                    payday:
                                        periods.find(
                                            (item) => item.start === start,
                                        )?.payday ?? data.payday,
                                })
                            }
                            options={periods.map(({ start, end, run_id }) => ({
                                value: start,
                                label: `${formatRange(start, end)}${run_id ? ' (has a payroll)' : ''}`,
                            }))}
                        />
                    )}
                </Field>
            )}
            <Field
                id="payday"
                label="Payday"
                error={errors.payday}
                hint={
                    data.payday &&
                    (isRegular
                        ? `${formatWeekday(data.payday)}, ${formatShortDate(data.payday)}.`
                        : `Covers basic pay earned in ${year}. The law sets December 24 as the last day to pay it.`)
                }
            >
                {(control) => (
                    <Input
                        {...control}
                        type="date"
                        value={data.payday}
                        onChange={(event) =>
                            form.setData('payday', event.target.value)
                        }
                    />
                )}
            </Field>
            <div className="flex flex-wrap items-center gap-3 lg:col-span-full">
                {!isRegular && (
                    <InputError
                        className="w-full"
                        role="alert"
                        message={
                            errors.period ??
                            (thirteenthYears.includes(year)
                                ? `There is already a 13th month payroll for ${year}.`
                                : undefined)
                        }
                    />
                )}
                <Button
                    type="submit"
                    disabled={
                        form.processing ||
                        Boolean(taken) ||
                        (!isRegular && thirteenthYears.includes(year))
                    }
                >
                    {form.processing && <Spinner />}
                    {form.processing ? 'Working it out' : 'Create draft'}
                </Button>
                <Button asChild variant="outline">
                    <Link href={index()}>Cancel</Link>
                </Button>
            </div>
        </form>
    );
}

NewPayroll.layout = {
    breadcrumbs: [
        { title: 'Payroll', href: index() },
        { title: 'New payroll', href: create() },
    ],
};
