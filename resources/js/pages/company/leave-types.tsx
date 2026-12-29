import { Head, useForm } from '@inertiajs/react';
import { ListPlus, Plus } from 'lucide-react';
import LeaveTypeController from '@/actions/App/Http/Controllers/Company/LeaveTypeController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { CheckboxField, Field, SelectInput } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import type { PresetField } from '@/components/data/preset-review';
import { PresetReview } from '@/components/data/preset-review';
import { RecordList, statusFilter } from '@/components/data/record-list';
import { RowActions } from '@/components/data/row-actions';
import { StatusText } from '@/components/data/status-text';
import { Note } from '@/components/leave/note';
import { textareaClass } from '@/components/leave/textarea';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { usePresetReview } from '@/hooks/use-preset-review';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatDayMonth } from '@/lib/dates';
import { legalWarnings } from '@/lib/leave';
import { index } from '@/routes/company/leave-types';
import type { Preset } from '@/types/company';
import type { ListFilters, Paginated } from '@/types';

type LeaveType = {
    id: number;
    name: string;
    code: string;
    days_per_year: string;
    balance_basis: string;
    counts_calendar_days: boolean | null;
    eligibility: string;
    eligibility_months: number | null;
    first_year: string;
    unused_policy: string;
    carry_max_days: string | null;
    carry_expires: string | null;
    /** The law behind it, by preset key. */
    law: string | null;
    is_paid: boolean;
    notes: string | null;
    is_active: boolean;
};

type Props = {
    leaveTypes: Paginated<LeaveType>;
    presets: Preset[];
    /** Preset keys of the legal leaves, by name in lower case. */
    lawNames: Record<string, string>;
    filters: ListFilters;
};

const payOptions = [
    { value: 'paid', label: 'Paid' },
    { value: 'unpaid', label: 'Unpaid' },
];

const basisOptions = [
    { value: 'yearly', label: 'A number of days each year' },
    { value: 'event', label: 'Each time it happens' },
    { value: 'none', label: 'No limit' },
];

const eligibilityOptions = [
    { value: 'regular', label: 'Regular employees only' },
    { value: 'everyone', label: 'Everyone, from the date hired' },
    { value: 'months', label: 'After some months of service' },
];

const unusedOptions = [
    { value: 'forfeit', label: 'Forfeited' },
    { value: 'carry', label: 'Carried over' },
    { value: 'cash', label: 'Converted to cash' },
];

/** Months end on different days, and February 29 is not in every year. */
const MONTH_ENDS = [
    '01-31',
    '02-28',
    '03-31',
    '04-30',
    '05-31',
    '06-30',
    '07-31',
    '08-31',
    '09-30',
    '10-31',
    '11-30',
    '12-31',
];
const NEVER = 'never';

const yearlyOnly = (
    presets: Preset[],
    field: 'eligibility' | 'unused_policy',
    options: typeof unusedOptions,
    label: string,
): Pick<PresetField, 'render'> => ({
    render: (control, value, onChange) => {
        const preset = presets.find(({ key }) =>
            control.id.startsWith(`${key}-`),
        );

        return preset?.values.balance_basis === 'yearly' ? (
            <SelectInput
                {...control}
                value={String(value)}
                onValueChange={onChange}
                // The months themselves are set in the form of a saved type.
                options={options.filter(
                    (option) =>
                        option.value !== 'months' ||
                        preset.values[field] === 'months',
                )}
            />
        ) : (
            <span
                id={control.id}
                className="flex min-h-9 items-center text-sm text-muted-foreground"
            >
                {label}
            </span>
        );
    },
});

const presetFields = (presets: Preset[]): PresetField[] => [
    {
        key: 'name',
        label: 'Name',
        width: 'minmax(0,1fr)',
        input: { maxLength: 100 },
    },
    { key: 'code', label: 'Code', width: '6rem', input: { maxLength: 20 } },
    {
        key: 'days_per_year',
        label: 'Days',
        width: '7rem',
        input: { inputMode: 'decimal', maxLength: 6 },
    },
    {
        key: 'is_paid',
        label: 'Pay',
        width: '7rem',
        render: (control, value, onChange) => (
            <SelectInput
                {...control}
                value={value ? 'paid' : 'unpaid'}
                onValueChange={(next) => onChange(next === 'paid')}
                options={payOptions}
            />
        ),
    },
    {
        key: 'eligibility',
        label: 'Who gets it',
        width: '15rem',
        wide: true,
        ...yearlyOnly(
            presets,
            'eligibility',
            eligibilityOptions,
            'Anyone who qualifies',
        ),
    },
    {
        key: 'unused_policy',
        label: 'Unused days',
        width: '11rem',
        wide: true,
        ...yearlyOnly(
            presets,
            'unused_policy',
            unusedOptions,
            'Not a yearly balance',
        ),
    },
];

/** 5.00 to 5, 2.50 to 2.5 */
const formatDays = (days: string): string => String(Number(days));

const columns: Column<LeaveType>[] = [
    { key: 'name', header: 'Name', sort: 'name', cell: ({ name }) => name },
    { key: 'code', header: 'Code', sort: 'code', cell: ({ code }) => code },
    {
        key: 'days',
        header: 'Days',
        sort: 'days_per_year',
        cell: ({ days_per_year, balance_basis }) =>
            balance_basis === 'none'
                ? 'No limit'
                : `${formatDays(days_per_year)} ${balance_basis === 'event' ? 'each time' : 'a year'}`,
    },
    {
        key: 'paid',
        header: 'Pay',
        cell: ({ is_paid }) => (is_paid ? 'Paid' : 'Unpaid'),
    },
    {
        key: 'eligibility',
        header: 'Who gets it',
        cell: ({ balance_basis, eligibility, eligibility_months }) =>
            balance_basis !== 'yearly'
                ? 'Anyone who qualifies'
                : eligibility === 'months'
                  ? `After ${eligibility_months} months`
                  : eligibility === 'regular'
                    ? 'Regular only'
                    : 'Everyone',
    },
    {
        key: 'unused',
        header: 'Unused days',
        cell: ({ balance_basis, unused_policy }) =>
            balance_basis === 'yearly' &&
            unusedOptions.find(({ value }) => value === unused_policy)?.label,
    },
    {
        key: 'notes',
        header: 'Notes',
        hideOnPhone: true,
        className: 'max-w-[60ch] text-muted-foreground',
        cell: ({ notes }) => notes,
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ is_active }) => <StatusText active={is_active} />,
    },
];

export default function LeaveTypes({
    leaveTypes,
    presets,
    lawNames,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<LeaveType>();
    const { form, deletion } = dialogs;
    const isEmpty = leaveTypes.total === 0 && !list.isFiltered;
    const review = usePresetReview(presets, isEmpty);

    return (
        <>
            <Head title="Leave Types" />
            <Page
                title="Leave Types"
                actions={
                    !review.isReviewing && (
                        <>
                            {review.hasPresets && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={review.open}
                                >
                                    <ListPlus />
                                    Add from presets
                                </Button>
                            )}
                            <Button type="button" onClick={dialogs.add}>
                                <Plus />
                                Add leave type
                            </Button>
                        </>
                    )
                }
            >
                <RecordList
                    label="leave types"
                    list={list}
                    records={leaveTypes}
                    columns={columns}
                    filters={[
                        {
                            key: 'paid',
                            label: 'Pay',
                            allLabel: 'Paid and unpaid',
                            options: payOptions,
                        },
                        statusFilter,
                    ]}
                    searchLabel="Search leave types"
                    actions={(leaveType) => (
                        <RowActions
                            name={leaveType.name}
                            onEdit={() => dialogs.edit(leaveType)}
                            onDelete={() => dialogs.askDelete(leaveType)}
                        />
                    )}
                    isEmpty={isEmpty || review.isReviewing}
                    empty={
                        review.isReviewing ? (
                            <PresetReview
                                label="leave types"
                                presets={presets}
                                fields={presetFields(presets)}
                                url={LeaveTypeController.storePresets.url()}
                                note="Leaves the law requires are selected. For the others, enter the days in your own policy and choose who gets them. Edit a saved leave type for more settings, such as a limit on carried days."
                                isEmpty={isEmpty}
                                onSaved={review.saved}
                                onCancel={review.close}
                            />
                        ) : (
                            <EmptyState title="No leave types yet">
                                Add each leave your people can take, with its
                                days per year.
                            </EmptyState>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit leave type' : 'Add leave type'}
            >
                <LeaveTypeForm
                    leaveType={form.record}
                    lawNames={lawNames}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={deletion.record.name}
                    url={LeaveTypeController.destroy.url(deletion.record.id)}
                />
            )}
        </>
    );
}

function LeaveTypeForm({
    leaveType,
    lawNames,
    onSaved,
}: {
    leaveType: LeaveType | null;
    lawNames: Record<string, string>;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        name: leaveType?.name ?? '',
        code: leaveType?.code ?? '',
        days_per_year: leaveType ? formatDays(leaveType.days_per_year) : '',
        balance_basis: leaveType?.balance_basis ?? 'yearly',
        counts_calendar_days: leaveType?.counts_calendar_days ?? false,
        eligibility: leaveType?.eligibility ?? 'regular',
        eligibility_months: String(leaveType?.eligibility_months ?? ''),
        first_year: leaveType?.first_year ?? 'full',
        unused_policy: leaveType?.unused_policy ?? 'forfeit',
        carry_max_days: leaveType?.carry_max_days
            ? formatDays(leaveType.carry_max_days)
            : '',
        carry_expires: leaveType?.carry_expires ?? '',
        is_paid: leaveType?.is_paid ?? true,
        notes: leaveType?.notes ?? '',
        is_active: leaveType?.is_active ?? true,
    });
    const isYearly = data.balance_basis === 'yearly';
    const warnings = legalWarnings(
        leaveType?.law ?? lawNames[data.name.trim().toLowerCase()] ?? null,
        data,
    );
    const select = (
        field: 'balance_basis' | 'eligibility' | 'first_year' | 'unused_policy',
        label: string,
        options: { value: string; label: string }[],
        hint?: string,
    ) => (
        <Field id={field} label={label} error={errors[field]} hint={hint}>
            {(control) => (
                <SelectInput
                    {...control}
                    value={data[field]}
                    onValueChange={(value) => setData(field, value)}
                    options={options}
                />
            )}
        </Field>
    );

    return (
        <SheetForm
            processing={processing}
            submitLabel={leaveType ? 'Save changes' : 'Add leave type'}
            onSubmit={(form) =>
                submit(
                    leaveType
                        ? LeaveTypeController.update(leaveType.id)
                        : LeaveTypeController.store(),
                    {
                        preserveScroll: true,
                        onSuccess: onSaved,
                        onError: () => focusFirstError(form),
                    },
                )
            }
        >
            <Field id="name" label="Name" error={errors.name}>
                {(control) => (
                    <Input
                        {...control}
                        value={data.name}
                        onChange={(event) =>
                            setData('name', event.target.value)
                        }
                        required
                        maxLength={100}
                    />
                )}
            </Field>
            <Field id="code" label="Code" error={errors.code}>
                {(control) => (
                    <Input
                        {...control}
                        value={data.code}
                        onChange={(event) =>
                            setData('code', event.target.value)
                        }
                        required
                        maxLength={20}
                    />
                )}
            </Field>
            {select('balance_basis', 'How it is given', basisOptions)}
            {data.balance_basis !== 'none' && (
                <Field
                    id="days_per_year"
                    label={isYearly ? 'Days per year' : 'Days each time'}
                    error={errors.days_per_year}
                >
                    {(control) => (
                        <Input
                            {...control}
                            inputMode="decimal"
                            value={data.days_per_year}
                            onChange={(event) =>
                                setData('days_per_year', event.target.value)
                            }
                            required
                            maxLength={6}
                        />
                    )}
                </Field>
            )}
            <CheckboxField
                id="counts_calendar_days"
                label="Count every calendar day"
                hint="Rest days and holidays use up days too, as in maternity leave."
                checked={data.counts_calendar_days}
                onCheckedChange={(checked) =>
                    setData('counts_calendar_days', checked)
                }
            />
            {isYearly && (
                <>
                    {select('eligibility', 'Who gets it', eligibilityOptions)}
                    {data.eligibility === 'months' && (
                        <Field
                            id="eligibility_months"
                            label="Months of service"
                            error={errors.eligibility_months}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    inputMode="numeric"
                                    maxLength={2}
                                    required
                                    value={data.eligibility_months}
                                    onChange={(event) =>
                                        setData(
                                            'eligibility_months',
                                            event.target.value,
                                        )
                                    }
                                />
                            )}
                        </Field>
                    )}
                    {select(
                        'first_year',
                        'Days in the first year',
                        [
                            { value: 'full', label: 'All days' },
                            {
                                value: 'prorated',
                                label: 'By months left in the year',
                            },
                        ],
                        data.first_year === 'prorated'
                            ? 'Counts from the month someone starts to have this leave, that month included. Rounded to the nearest half day.'
                            : undefined,
                    )}
                    {select(
                        'unused_policy',
                        'Unused days at the end of the year',
                        unusedOptions,
                        'Applied when you close the leave year. You can still change it for each person then.',
                    )}
                    {data.unused_policy === 'carry' && (
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field
                                id="carry_max_days"
                                label="Most days to carry"
                                optional
                                error={errors.carry_max_days}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        inputMode="decimal"
                                        maxLength={6}
                                        placeholder="No limit"
                                        value={data.carry_max_days}
                                        onChange={(event) =>
                                            setData(
                                                'carry_max_days',
                                                event.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field
                                id="carry_expires"
                                label="Usable until"
                                error={errors.carry_expires}
                            >
                                {(control) => (
                                    <SelectInput
                                        {...control}
                                        value={data.carry_expires || NEVER}
                                        onValueChange={(value) =>
                                            setData(
                                                'carry_expires',
                                                value === NEVER ? '' : value,
                                            )
                                        }
                                        options={[
                                            {
                                                value: NEVER,
                                                label: 'No end date',
                                            },
                                            ...MONTH_ENDS.map((day) => ({
                                                value: day,
                                                label: formatDayMonth(
                                                    `2027-${day}`,
                                                ),
                                            })),
                                        ]}
                                    />
                                )}
                            </Field>
                        </div>
                    )}
                </>
            )}
            {warnings.length > 0 && (
                <Note role="status">
                    <ul className="grid gap-2">
                        {warnings.map((warning) => (
                            <li key={warning}>{warning}</li>
                        ))}
                    </ul>
                </Note>
            )}
            {leaveType && (
                <p className="text-sm text-muted-foreground">
                    Changes apply to balances you set up and years you close
                    from now on. Saved balances stay the same.
                </p>
            )}
            <Field
                id="notes"
                label="Notes"
                optional
                error={errors.notes}
                hint="Who qualifies and what to ask for. Shown when you file this leave."
            >
                {(control) => (
                    <textarea
                        {...control}
                        rows={4}
                        value={data.notes}
                        onChange={(event) =>
                            setData('notes', event.target.value)
                        }
                        maxLength={500}
                        className={textareaClass}
                    />
                )}
            </Field>
            <CheckboxField
                id="is_paid"
                label="Paid leave"
                checked={data.is_paid}
                onCheckedChange={(checked) => setData('is_paid', checked)}
            />
            <CheckboxField
                id="is_active"
                label="Active"
                hint="Turn this off for a leave you no longer offer."
                checked={data.is_active}
                onCheckedChange={(checked) => setData('is_active', checked)}
            />
        </SheetForm>
    );
}

LeaveTypes.layout = {
    breadcrumbs: [{ title: 'Leave Types', href: index() }],
};
