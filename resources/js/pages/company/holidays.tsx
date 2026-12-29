import { Head, useForm } from '@inertiajs/react';
import { ListPlus, Plus } from 'lucide-react';
import HolidayController from '@/actions/App/Http/Controllers/Company/HolidayController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import type { Column } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import {
    focusFirstError,
    FormSheet,
    SheetForm,
} from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import type { PresetField } from '@/components/data/preset-review';
import { PresetReview } from '@/components/data/preset-review';
import { RecordList } from '@/components/data/record-list';
import { RowActions } from '@/components/data/row-actions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { usePresetReview } from '@/hooks/use-preset-review';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatDate, formatWeekday } from '@/lib/dates';
import { index } from '@/routes/company/holidays';
import type { Preset } from '@/types/company';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Holiday = { id: number; name: string; date: string; type: string };

type Props = {
    holidays: Paginated<Holiday>;
    years: number[];
    /** Holidays in the chosen year, before search and type. */
    yearTotal: number;
    types: SelectOption[];
    presets: Preset[];
    /** Null when the holidays of the chosen year are not proclaimed yet. */
    proclamation: { source: string; missing: string[] } | null;
    filters: ListFilters;
};

export default function Holidays({
    holidays,
    years,
    yearTotal,
    types,
    presets,
    proclamation,
    filters,
}: Props) {
    const list = useListState(filters, ['year']);
    const dialogs = useRecordDialogs<Holiday>();
    const { form, deletion } = dialogs;
    const isEmpty = yearTotal === 0;
    const review = usePresetReview(presets, isEmpty);
    const year = Number(filters.year);
    const typeLabels = Object.fromEntries(
        types.map(({ value, label }) => [value, label]),
    );
    const presetFields: PresetField[] = [
        {
            key: 'name',
            label: 'Name',
            width: 'minmax(0,1fr)',
            input: { maxLength: 150 },
        },
        {
            key: 'date',
            label: 'Date',
            width: '11rem',
            wide: true,
            input: { type: 'date', min: '2000-01-01', max: '2100-12-31' },
        },
        {
            key: 'type',
            label: 'Type',
            width: '18rem',
            wide: true,
            render: (control, value, onChange) => (
                <SelectInput
                    {...control}
                    value={String(value)}
                    onValueChange={onChange}
                    options={types}
                />
            ),
        },
    ];
    const columns: Column<Holiday>[] = [
        { key: 'name', header: 'Name', sort: 'name', cell: ({ name }) => name },
        {
            key: 'date',
            header: 'Date',
            sort: 'date',
            cell: ({ date }) => formatDate(date),
        },
        {
            key: 'weekday',
            header: 'Day',
            cell: ({ date }) => formatWeekday(date),
        },
        {
            key: 'type',
            header: 'Type',
            cell: ({ type }) => typeLabels[type],
        },
    ];

    return (
        <>
            <Head title="Holidays" />
            <Page
                title="Holidays"
                description="Paydays that fall on a regular holiday or a special non-working day can move earlier. Special working days do not move them."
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
                                    Add national holidays
                                </Button>
                            )}
                            <Button type="button" onClick={dialogs.add}>
                                <Plus />
                                Add holiday
                            </Button>
                        </>
                    )
                }
            >
                <RecordList
                    label="holidays"
                    list={list}
                    records={holidays}
                    columns={columns}
                    filters={[
                        {
                            key: 'year',
                            label: 'Year',
                            options: years.map((option) => ({
                                value: String(option),
                                label: String(option),
                            })),
                        },
                        {
                            key: 'type',
                            label: 'Type',
                            allLabel: 'Any type',
                            options: types,
                        },
                    ]}
                    searchLabel="Search holidays"
                    actions={(holiday) => (
                        <RowActions
                            name={holiday.name}
                            onEdit={() => dialogs.edit(holiday)}
                            onDelete={() => dialogs.askDelete(holiday)}
                        />
                    )}
                    isEmpty={isEmpty || review.isReviewing}
                    empty={
                        review.isReviewing ? (
                            <PresetReview
                                label="holidays"
                                presets={presets}
                                fields={presetFields}
                                url={HolidayController.storePresets.url()}
                                key={year}
                                note={
                                    proclamation && (
                                        <>
                                            Dates from {proclamation.source}.
                                            {proclamation.missing.length > 0 &&
                                                ` ${proclamation.missing.join(' and ')} ${year} are not included, because their dates are not proclaimed yet. Add them once they are.`}
                                        </>
                                    )
                                }
                                isEmpty={isEmpty}
                                onSaved={review.saved}
                                onCancel={review.close}
                            />
                        ) : (
                            <EmptyState title={`No holidays for ${year} yet`}>
                                {proclamation
                                    ? 'Add the national holidays, then your city or company holidays.'
                                    : `The national holidays for ${year} are not proclaimed yet. Add them once they are.`}
                            </EmptyState>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit holiday' : 'Add holiday'}
            >
                <HolidayForm
                    holiday={form.record}
                    types={types}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={deletion.record.name}
                    url={HolidayController.destroy.url(deletion.record.id)}
                >
                    {formatDate(deletion.record.date)} becomes an ordinary day
                    for your company.
                </ConfirmDelete>
            )}
        </>
    );
}

function HolidayForm({
    holiday,
    types,
    onSaved,
}: {
    holiday: Holiday | null;
    types: SelectOption[];
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        name: holiday?.name ?? '',
        date: holiday?.date ?? '',
        type: holiday?.type ?? '',
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel={holiday ? 'Save changes' : 'Add holiday'}
            onSubmit={(form) =>
                submit(
                    holiday
                        ? HolidayController.update(holiday.id)
                        : HolidayController.store(),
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
                        maxLength={150}
                    />
                )}
            </Field>
            <Field id="date" label="Date" error={errors.date}>
                {(control) => (
                    <Input
                        {...control}
                        type="date"
                        min="2000-01-01"
                        max="2100-12-31"
                        value={data.date}
                        onChange={(event) =>
                            setData('date', event.target.value)
                        }
                        required
                    />
                )}
            </Field>
            <Field
                id="type"
                label="Type"
                error={errors.type}
                hint="Use the type in the proclamation or local ordinance. It decides the holiday pay."
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.type}
                        onValueChange={(value) => setData('type', value)}
                        options={types}
                    />
                )}
            </Field>
        </SheetForm>
    );
}

Holidays.layout = {
    breadcrumbs: [{ title: 'Holidays', href: index() }],
};
