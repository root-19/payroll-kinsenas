import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    Plus,
    Printer,
} from 'lucide-react';
import { useState } from 'react';
import { Field, SelectInput } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import type { PayslipData } from '@/components/payroll/payslip';
import { Payslip } from '@/components/payroll/payslip';
import type { RunSummary } from '@/components/payroll/run';
import { peso, RunStatus } from '@/components/payroll/run';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDayMonth, formatMinutes, formatWeekday } from '@/lib/dates';
import { show as employeePage } from '@/routes/employees';
import {
    index,
    item as itemPage,
    payslip as payslipFile,
    show as runPage,
} from '@/routes/payroll/runs';
import { destroy, store } from '@/routes/payroll/runs/adjustments';
import type { SelectOption } from '@/types';

type Day = {
    date: string;
    state: 'worked' | 'absent' | 'unrecorded' | 'off';
    kind: string;
    rest?: boolean;
    worked?: number;
    late?: number;
    undertime?: number;
    overtime?: number;
    night?: number;
    overtimeNight?: number;
    paidLeave?: string;
    unpaidLeave?: string;
    holiday?: string;
    leave?: string;
    assumed?: boolean;
};

type Adjustment = {
    id: number;
    kind:
        | 'earning'
        | 'deduction'
        | 'defer_loan'
        | 'defer_contributions'
        | 'other_basic';
    label: string | null;
    amount: string;
    payroll_loan_id: number | null;
    tax_label: string | null;
};

type Loan = {
    id: number;
    name: string;
    balance: string;
    amortization: string;
    deferral_id: number | null;
};

type Props = {
    run: RunSummary;
    payslip: PayslipData;
    employeeId: number | null;
    days: Day[];
    warnings: string[];
    previous: number | null;
    next: number | null;
    adjustments: Adjustment[];
    loans: Loan[];
    taxTreatments: SelectOption[];
};

export default function PayrollItem({
    run,
    payslip,
    employeeId,
    days,
    warnings,
    previous,
    next,
    adjustments,
    loans,
    taxTreatments,
}: Props) {
    const [adding, setAdding] = useState(false);
    const [saving, setSaving] = useState(false);
    const isDraft = run.status === 'draft';
    const isLocked = run.status === 'approved' || run.status === 'paid';
    const isRegular = run.type === 'regular';
    const deferral = adjustments.find(
        ({ kind }) => kind === 'defer_contributions',
    );
    const byHand = adjustments.filter(
        ({ kind }) => !['defer_loan', 'defer_contributions'].includes(kind),
    );
    const options = {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
    };
    const remove = (id: number) =>
        router.delete(destroy.url([run.id, id]), options);
    const leaveForLater = (values: Record<string, string | number>) =>
        router.post(store.url([run.id, payslip.id]), values, options);

    return (
        <>
            <Head title={`${payslip.title}, ${payslip.employee.name}`} />
            <Page
                title={payslip.employee.name}
                description={
                    <>
                        <Link
                            href={runPage(run.id)}
                            className="text-foreground underline underline-offset-4"
                        >
                            Back to the payroll
                        </Link>
                        . <RunStatus run={run} />.
                        {employeeId !== null && (
                            <>
                                {' '}
                                <Link
                                    href={employeePage(employeeId)}
                                    className="text-foreground underline underline-offset-4"
                                >
                                    Employee record
                                </Link>
                            </>
                        )}
                    </>
                }
                actions={
                    <>
                        <Step run={run.id} item={previous} label="Previous" />
                        <Step run={run.id} item={next} label="Next" />
                        {isLocked && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => window.print()}
                                >
                                    <Printer />
                                    Print
                                </Button>
                                <Button asChild>
                                    <a
                                        href={payslipFile.url([
                                            run.id,
                                            payslip.id,
                                        ])}
                                    >
                                        <Download />
                                        Download PDF
                                    </a>
                                </Button>
                            </>
                        )}
                    </>
                }
            >
                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
                    <div className="grid min-w-0 gap-6">
                        {warnings.length > 0 && !isLocked && (
                            <section
                                aria-label="To check"
                                className="rounded-lg border border-gold-ink/60 px-4 py-4 text-sm sm:px-6"
                            >
                                <h2 className="font-medium">To check</h2>
                                <ul className="mt-2 grid gap-1.5 text-muted-foreground">
                                    {warnings.map((warning) => (
                                        <li key={warning}>{warning}</li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        <Payslip payslip={payslip} />
                    </div>

                    <div className="grid min-w-0 gap-6">
                        {(isDraft || byHand.length > 0) && (
                            <section aria-label="Adjustments">
                                <div className="flex items-center justify-between gap-4">
                                    <h2 className="font-medium">Adjustments</h2>
                                    {isDraft && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setAdding(true)}
                                        >
                                            <Plus />
                                            Add
                                        </Button>
                                    )}
                                </div>
                                <ul className="mt-2 divide-y border-y text-sm">
                                    {byHand.length === 0 && (
                                        <li className="py-2 text-muted-foreground">
                                            None. Adjustments stay when the
                                            figures are updated.
                                        </li>
                                    )}
                                    {byHand.map((adjustment) => (
                                        <li
                                            key={adjustment.id}
                                            className="flex items-center justify-between gap-3 py-2"
                                        >
                                            <span className="min-w-0 wrap-anywhere">
                                                {adjustment.kind ===
                                                'other_basic'
                                                    ? 'Basic pay earned elsewhere this year'
                                                    : adjustment.label}
                                                <span className="block text-muted-foreground">
                                                    {adjustment.kind ===
                                                    'deduction'
                                                        ? 'Deduction'
                                                        : (adjustment.tax_label ??
                                                          'Part of the 13th month base')}
                                                </span>
                                            </span>
                                            <span className="flex shrink-0 items-center gap-1 tabular-nums">
                                                {peso(adjustment.amount)}
                                                {isDraft && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        disabled={saving}
                                                        aria-label={`Remove ${adjustment.label ?? 'basic pay earned elsewhere'}`}
                                                        onClick={() =>
                                                            remove(
                                                                adjustment.id,
                                                            )
                                                        }
                                                    >
                                                        Remove
                                                    </Button>
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        {isDraft && isRegular && (
                            <section aria-label="Leave for a later payroll">
                                <h2 className="font-medium">
                                    Leave for a later payroll
                                </h2>
                                <ul className="mt-2 divide-y border-y text-sm">
                                    {loans.map((loan) => (
                                        <Deferrable
                                            key={loan.id}
                                            name={loan.name}
                                            note={`${peso(loan.amortization)} per payroll, ${peso(loan.balance)} left`}
                                            isDeferred={
                                                loan.deferral_id !== null
                                            }
                                            disabled={saving}
                                            onToggle={() =>
                                                loan.deferral_id === null
                                                    ? leaveForLater({
                                                          kind: 'defer_loan',
                                                          payroll_loan_id:
                                                              loan.id,
                                                      })
                                                    : remove(loan.deferral_id)
                                            }
                                        />
                                    ))}
                                    <Deferrable
                                        name="SSS, PhilHealth and Pag-IBIG"
                                        note="Taken at the next cut-off of the same month, if there is one"
                                        isDeferred={deferral !== undefined}
                                        disabled={saving}
                                        onToggle={() =>
                                            deferral
                                                ? remove(deferral.id)
                                                : leaveForLater({
                                                      kind: 'defer_contributions',
                                                  })
                                        }
                                    />
                                </ul>
                            </section>
                        )}

                        {days.length > 0 && <Days days={days} />}
                    </div>
                </div>
            </Page>

            <FormSheet
                open={adding}
                onOpenChange={setAdding}
                title="Add adjustment"
                description="For this employee in this payroll only."
            >
                <AdjustmentForm
                    url={store.url([run.id, payslip.id])}
                    isRegular={isRegular}
                    taxTreatments={taxTreatments}
                    onSaved={() => setAdding(false)}
                />
            </FormSheet>
        </>
    );
}

function Step({
    run,
    item,
    label,
}: {
    run: number;
    item: number | null;
    label: 'Previous' | 'Next';
}) {
    const icon = label === 'Previous' ? <ChevronLeft /> : <ChevronRight />;

    return item === null ? (
        <Button
            type="button"
            variant="outline"
            size="icon"
            disabled
            aria-label={`${label} employee`}
        >
            {icon}
        </Button>
    ) : (
        <Button asChild variant="outline" size="icon">
            <Link
                href={itemPage([run, item])}
                aria-label={`${label} employee`}
                title={`${label} employee`}
            >
                {icon}
            </Link>
        </Button>
    );
}

function Deferrable({
    name,
    note,
    isDeferred,
    disabled,
    onToggle,
}: {
    name: string;
    note: string;
    isDeferred: boolean;
    disabled: boolean;
    onToggle: () => void;
}) {
    return (
        <li className="flex items-center justify-between gap-3 py-2">
            <span className="min-w-0">
                {name}
                <span className="block text-muted-foreground">
                    {isDeferred ? 'Not deducted in this payroll' : note}
                </span>
            </span>
            <Button
                type="button"
                size="sm"
                variant="outline"
                disabled={disabled}
                aria-label={
                    isDeferred
                        ? `Deduct ${name} in this payroll`
                        : `Leave ${name} for a later payroll`
                }
                onClick={onToggle}
            >
                {isDeferred ? 'Deduct now' : 'Leave for later'}
            </Button>
        </li>
    );
}

/** What happened on a day, in the order that matters for pay. */
const dayText = (day: Day): string => {
    const share = Number(day.paidLeave ?? 0) + Number(day.unpaidLeave ?? 0);
    const parts = [
        day.holiday,
        day.rest && 'Rest day',
        day.leave &&
            `${day.leave}${share === 0.5 ? ', half day' : ''}${day.unpaidLeave ? ', unpaid' : ''}`,
        day.state === 'worked' &&
            (day.assumed
                ? 'Counted as worked'
                : `Worked ${formatMinutes(day.worked ?? 0)}`),
        day.state === 'absent' &&
            (day.assumed ? 'Counted as absent' : 'Absent'),
        day.state === 'unrecorded' && 'No attendance',
        day.late && `late ${formatMinutes(day.late)}`,
        day.undertime && `undertime ${formatMinutes(day.undertime)}`,
        day.overtime && `overtime ${formatMinutes(day.overtime)}`,
        (day.night || day.overtimeNight) &&
            `night ${formatMinutes((day.night ?? 0) + (day.overtimeNight ?? 0))}`,
    ];

    return parts.filter(Boolean).join(', ');
};

function Days({ days }: { days: Day[] }) {
    return (
        <section aria-label="Days">
            <h2 className="font-medium">Days in this period</h2>
            <ul className="mt-2 divide-y border-y text-sm">
                {days.map((day) => (
                    <li key={day.date} className="flex gap-4 py-1.5">
                        <span className="w-24 shrink-0 text-muted-foreground tabular-nums">
                            {formatWeekday(day.date).slice(0, 3)}{' '}
                            {formatDayMonth(day.date)}
                        </span>
                        <span className="min-w-0 wrap-anywhere">
                            {dayText(day) || 'Day off'}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function AdjustmentForm({
    url,
    isRegular,
    taxTreatments,
    onSaved,
}: {
    url: string;
    isRegular: boolean;
    taxTreatments: SelectOption[];
    onSaved: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        kind: isRegular ? 'earning' : 'other_basic',
        label: '',
        amount: '',
        tax_treatment: 'taxable',
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel="Add adjustment"
            onSubmit={(form) =>
                post(url, {
                    preserveScroll: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(form),
                })
            }
        >
            <Field id="kind" label="Kind" error={errors.kind}>
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.kind}
                        onValueChange={(kind) => setData('kind', kind)}
                        options={[
                            { value: 'earning', label: 'Add to pay' },
                            { value: 'deduction', label: 'Take from pay' },
                            ...(isRegular
                                ? []
                                : [
                                      {
                                          value: 'other_basic',
                                          label: 'Basic pay earned elsewhere this year',
                                      },
                                  ]),
                        ]}
                    />
                )}
            </Field>
            {data.kind !== 'other_basic' && (
                <Field
                    id="label"
                    label="Name on the payslip"
                    error={errors.label}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={data.label}
                            maxLength={100}
                            onChange={(event) =>
                                setData('label', event.target.value)
                            }
                        />
                    )}
                </Field>
            )}
            <Field
                id="amount"
                label="Amount"
                error={errors.amount}
                hint={
                    data.kind === 'other_basic'
                        ? 'Total basic pay before these payrolls started. One twelfth of it is added.'
                        : undefined
                }
            >
                {(control) => (
                    <Input
                        {...control}
                        inputMode="decimal"
                        placeholder="0.00"
                        value={data.amount}
                        onChange={(event) =>
                            setData('amount', event.target.value)
                        }
                    />
                )}
            </Field>
            {data.kind === 'earning' && (
                <Field
                    id="tax_treatment"
                    label="Tax"
                    error={errors.tax_treatment}
                >
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={data.tax_treatment}
                            onValueChange={(tax) =>
                                setData('tax_treatment', tax)
                            }
                            options={taxTreatments}
                        />
                    )}
                </Field>
            )}
        </SheetForm>
    );
}

PayrollItem.layout = {
    breadcrumbs: [{ title: 'Payroll', href: index() }],
};
