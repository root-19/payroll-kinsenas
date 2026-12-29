import { Head, useForm } from '@inertiajs/react';
import { ListPlus, Plus } from 'lucide-react';
import WorkShiftController from '@/actions/App/Http/Controllers/Company/WorkShiftController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { CheckboxField, Field } from '@/components/data/field';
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
import { WorkDaysPicker } from '@/components/data/work-days-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { usePresetReview } from '@/hooks/use-preset-review';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatMinutes, formatTime, formatWorkDays } from '@/lib/dates';
import { index } from '@/routes/company/work-shifts';
import type { Preset } from '@/types/company';
import type { ListFilters, Paginated } from '@/types';

type WorkShift = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
    break_minutes: number;
    grace_minutes: number;
    work_days: number[];
    is_active: boolean;
    paid_minutes: number;
    is_overnight: boolean;
};

type Props = {
    workShifts: Paginated<WorkShift>;
    presets: Preset[];
    businessType: string | null;
    filters: ListFilters;
};

const presetFields: PresetField[] = [
    {
        key: 'name',
        label: 'Name',
        width: 'minmax(0,1fr)',
        input: { maxLength: 100 },
    },
    {
        key: 'starts_at',
        label: 'Start',
        width: '8.5rem',
        input: { type: 'time' },
    },
    {
        key: 'ends_at',
        label: 'End',
        width: '8.5rem',
        input: { type: 'time' },
    },
    {
        key: 'break_minutes',
        label: 'Break (min)',
        width: '6rem',
        input: { type: 'number', min: 0, inputMode: 'numeric' },
    },
    {
        key: 'grace_minutes',
        label: 'Grace (min)',
        width: '6rem',
        input: { type: 'number', min: 0, max: 120, inputMode: 'numeric' },
    },
    {
        key: 'work_days',
        label: 'Work days',
        width: '19rem',
        wide: true,
        render: ({ id, disabled, ...control }, value, onChange) => (
            <WorkDaysPicker
                id={id}
                disabled={disabled}
                aria-describedby={control['aria-describedby']}
                value={value as number[]}
                onChange={onChange}
            />
        ),
    },
];

const columns: Column<WorkShift>[] = [
    { key: 'name', header: 'Name', sort: 'name', cell: ({ name }) => name },
    {
        key: 'time',
        header: 'Time',
        sort: 'starts_at',
        cell: (shift) => (
            <span>
                {formatTime(shift.starts_at)} to {formatTime(shift.ends_at)}
                {shift.is_overnight && (
                    <span className="text-muted-foreground"> next day</span>
                )}
            </span>
        ),
    },
    {
        key: 'days',
        header: 'Work days',
        cell: ({ work_days }) => formatWorkDays(work_days),
    },
    {
        key: 'paid',
        header: 'Paid hours',
        align: 'right',
        cell: ({ paid_minutes }) => formatMinutes(paid_minutes),
    },
    {
        key: 'break',
        header: 'Unpaid break',
        align: 'right',
        cell: ({ break_minutes }) => formatMinutes(break_minutes),
    },
    {
        key: 'grace',
        header: 'Grace period',
        align: 'right',
        cell: ({ grace_minutes }) => formatMinutes(grace_minutes),
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ is_active }) => <StatusText active={is_active} />,
    },
];

export default function WorkShifts({
    workShifts,
    presets,
    businessType,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<WorkShift>();
    const { form, deletion } = dialogs;
    const isEmpty = workShifts.total === 0 && !list.isFiltered;
    const review = usePresetReview(presets, isEmpty);

    return (
        <>
            <Head title="Work Shifts" />
            <Page
                title="Work Shifts"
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
                                Add work shift
                            </Button>
                        </>
                    )
                }
            >
                <RecordList
                    label="work shifts"
                    list={list}
                    records={workShifts}
                    columns={columns}
                    filters={[statusFilter]}
                    searchLabel="Search work shifts"
                    actions={(shift) => (
                        <RowActions
                            name={shift.name}
                            onEdit={() => dialogs.edit(shift)}
                            onDelete={() => dialogs.askDelete(shift)}
                        />
                    )}
                    isEmpty={isEmpty || review.isReviewing}
                    empty={
                        review.isReviewing ? (
                            <PresetReview
                                label="work shifts"
                                presets={presets}
                                fields={presetFields}
                                url={WorkShiftController.storePresets.url()}
                                businessType={businessType}
                                isEmpty={isEmpty}
                                onSaved={review.saved}
                                onCancel={review.close}
                            />
                        ) : (
                            <EmptyState title="No work shifts yet">
                                Add the hours your people work, such as 8:00 AM
                                to 5:00 PM with a 1-hour lunch. Night shifts
                                that end the next day work too.
                            </EmptyState>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit work shift' : 'Add work shift'}
            >
                <WorkShiftForm
                    shift={form.record}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={deletion.record.name}
                    url={WorkShiftController.destroy.url(deletion.record.id)}
                />
            )}
        </>
    );
}

/** Same rule as WorkShift::paidMinutes on the server. Null until it adds up. */
const paidMinutes = (
    startsAt: string,
    endsAt: string,
    breakMinutes: number,
): number | null => {
    const toMinutes = (time: string) => {
        const [hours, minutes] = time.split(':').map(Number);

        return hours * 60 + minutes;
    };
    const length = toMinutes(endsAt) - toMinutes(startsAt);

    if (!Number.isFinite(length) || length === 0) {
        return null;
    }

    const paid = (length > 0 ? length : length + 24 * 60) - breakMinutes;

    return paid > 0 ? paid : null;
};

function WorkShiftForm({
    shift,
    onSaved,
}: {
    shift: WorkShift | null;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        name: shift?.name ?? '',
        starts_at: shift?.starts_at ?? '08:00',
        ends_at: shift?.ends_at ?? '17:00',
        break_minutes: String(shift?.break_minutes ?? 60),
        grace_minutes: String(shift?.grace_minutes ?? 0),
        work_days: shift?.work_days ?? [1, 2, 3, 4, 5],
        is_active: shift?.is_active ?? true,
    });
    const paid = paidMinutes(
        data.starts_at,
        data.ends_at,
        Number(data.break_minutes),
    );
    const isOvernight = data.ends_at < data.starts_at;
    const daysError =
        errors.work_days ??
        Object.entries(errors).find(([key]) =>
            key.startsWith('work_days.'),
        )?.[1];

    return (
        <SheetForm
            processing={processing}
            submitLabel={shift ? 'Save changes' : 'Add work shift'}
            onSubmit={(form) =>
                submit(
                    shift
                        ? WorkShiftController.update(shift.id)
                        : WorkShiftController.store(),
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
            <div className="grid grid-cols-2 gap-5">
                <Field id="starts_at" label="Start" error={errors.starts_at}>
                    {(control) => (
                        <Input
                            {...control}
                            type="time"
                            value={data.starts_at}
                            onChange={(event) =>
                                setData('starts_at', event.target.value)
                            }
                            required
                        />
                    )}
                </Field>
                <Field id="ends_at" label="End" error={errors.ends_at}>
                    {(control) => (
                        <Input
                            {...control}
                            type="time"
                            value={data.ends_at}
                            onChange={(event) =>
                                setData('ends_at', event.target.value)
                            }
                            required
                        />
                    )}
                </Field>
                <Field
                    id="break_minutes"
                    label="Unpaid break (minutes)"
                    error={errors.break_minutes}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="number"
                            min={0}
                            inputMode="numeric"
                            value={data.break_minutes}
                            onChange={(event) =>
                                setData('break_minutes', event.target.value)
                            }
                            required
                        />
                    )}
                </Field>
                <Field
                    id="grace_minutes"
                    label="Grace period (minutes)"
                    error={errors.grace_minutes}
                    hint="How late someone can clock in without being marked late."
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="number"
                            min={0}
                            max={120}
                            inputMode="numeric"
                            value={data.grace_minutes}
                            onChange={(event) =>
                                setData('grace_minutes', event.target.value)
                            }
                            required
                        />
                    )}
                </Field>
            </div>
            <p
                aria-live="polite"
                className="rounded-md bg-muted px-3 py-2 text-sm"
            >
                {paid === null
                    ? 'Paid hours show here once the times and break add up.'
                    : `${formatMinutes(paid)} paid per day${isOvernight ? ', ending the next day' : ''}.`}
            </p>
            <fieldset className="grid gap-1.5">
                <legend className="mb-1.5 text-sm leading-none font-medium">
                    Work days
                </legend>
                <WorkDaysPicker
                    aria-describedby={daysError ? 'work_days-error' : undefined}
                    value={data.work_days}
                    onChange={(days) => setData('work_days', days)}
                />
                <InputError id="work_days-error" message={daysError} />
            </fieldset>
            <CheckboxField
                id="is_active"
                label="Active"
                hint="Turn this off for a shift you no longer schedule."
                checked={data.is_active}
                onCheckedChange={(checked) => setData('is_active', checked)}
            />
        </SheetForm>
    );
}

WorkShifts.layout = {
    breadcrumbs: [{ title: 'Work Shifts', href: index() }],
};
