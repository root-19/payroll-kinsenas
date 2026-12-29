import { Head, useForm } from '@inertiajs/react';
import { ListPlus, Plus } from 'lucide-react';
import SalaryGradeController from '@/actions/App/Http/Controllers/Company/SalaryGradeController';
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
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { usePresetReview } from '@/hooks/use-preset-review';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatPeso } from '@/lib/format';
import { index } from '@/routes/company/salary-grades';
import type { Preset } from '@/types/company';
import type { ListFilters, Paginated } from '@/types';

type SalaryGrade = {
    id: number;
    name: string;
    code: string | null;
    min_monthly_pay: string;
    max_monthly_pay: string;
    is_active: boolean;
    positions_count: number;
};

type Props = {
    salaryGrades: Paginated<SalaryGrade>;
    presets: Preset[];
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
        key: 'code',
        label: 'Code',
        width: '8rem',
        wide: true,
        input: { maxLength: 20 },
    },
    {
        key: 'min_monthly_pay',
        label: 'Minimum monthly pay (₱)',
        width: '14rem',
        input: { inputMode: 'decimal', maxLength: 15 },
    },
    {
        key: 'max_monthly_pay',
        label: 'Maximum monthly pay (₱)',
        width: '14rem',
        input: { inputMode: 'decimal', maxLength: 15 },
    },
];

const columns: Column<SalaryGrade>[] = [
    { key: 'name', header: 'Name', sort: 'name', cell: ({ name }) => name },
    { key: 'code', header: 'Code', sort: 'code', cell: ({ code }) => code },
    {
        key: 'min',
        header: 'Minimum monthly pay',
        sort: 'min_monthly_pay',
        align: 'right',
        cell: ({ min_monthly_pay }) => formatPeso(Number(min_monthly_pay)),
    },
    {
        key: 'max',
        header: 'Maximum monthly pay',
        sort: 'max_monthly_pay',
        align: 'right',
        cell: ({ max_monthly_pay }) => formatPeso(Number(max_monthly_pay)),
    },
    {
        key: 'positions',
        header: 'Positions',
        align: 'right',
        cell: ({ positions_count }) => positions_count,
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ is_active }) => <StatusText active={is_active} />,
    },
];

export default function SalaryGrades({
    salaryGrades,
    presets,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<SalaryGrade>();
    const { form, deletion } = dialogs;
    const isEmpty = salaryGrades.total === 0 && !list.isFiltered;
    const review = usePresetReview(presets, isEmpty);

    return (
        <>
            <Head title="Salary Grades" />
            <Page
                title="Salary Grades"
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
                                Add salary grade
                            </Button>
                        </>
                    )
                }
            >
                <RecordList
                    label="salary grades"
                    list={list}
                    records={salaryGrades}
                    columns={columns}
                    filters={[statusFilter]}
                    searchLabel="Search salary grades"
                    actions={(grade) => (
                        <RowActions
                            name={grade.name}
                            onEdit={() => dialogs.edit(grade)}
                            onDelete={() => dialogs.askDelete(grade)}
                        />
                    )}
                    isEmpty={isEmpty || review.isReviewing}
                    empty={
                        review.isReviewing ? (
                            <PresetReview
                                label="salary grades"
                                presets={presets}
                                fields={presetFields}
                                url={SalaryGradeController.storePresets.url()}
                                note="The ranges are starting values, not market rates. Adjust them, and check the current minimum wage in your region."
                                isEmpty={isEmpty}
                                onSaved={review.saved}
                                onCancel={review.close}
                            />
                        ) : (
                            <EmptyState title="No salary grades yet">
                                A grade sets the lowest and highest monthly pay
                                for the positions that use it. You can skip this
                                if you set pay per person.
                            </EmptyState>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit salary grade' : 'Add salary grade'}
            >
                <SalaryGradeForm
                    grade={form.record}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={deletion.record.name}
                    url={SalaryGradeController.destroy.url(deletion.record.id)}
                />
            )}
        </>
    );
}

function SalaryGradeForm({
    grade,
    onSaved,
}: {
    grade: SalaryGrade | null;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        name: grade?.name ?? '',
        code: grade?.code ?? '',
        min_monthly_pay: grade?.min_monthly_pay ?? '',
        max_monthly_pay: grade?.max_monthly_pay ?? '',
        is_active: grade?.is_active ?? true,
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel={grade ? 'Save changes' : 'Add salary grade'}
            onSubmit={(form) =>
                submit(
                    grade
                        ? SalaryGradeController.update(grade.id)
                        : SalaryGradeController.store(),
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
            <Field id="code" label="Code" optional error={errors.code}>
                {(control) => (
                    <Input
                        {...control}
                        value={data.code}
                        onChange={(event) =>
                            setData('code', event.target.value)
                        }
                        maxLength={20}
                    />
                )}
            </Field>
            <div className="grid gap-5 sm:grid-cols-2">
                <Field
                    id="min_monthly_pay"
                    label="Minimum monthly pay (₱)"
                    error={errors.min_monthly_pay}
                >
                    {(control) => (
                        <Input
                            {...control}
                            inputMode="decimal"
                            value={data.min_monthly_pay}
                            onChange={(event) =>
                                setData('min_monthly_pay', event.target.value)
                            }
                            required
                            maxLength={15}
                        />
                    )}
                </Field>
                <Field
                    id="max_monthly_pay"
                    label="Maximum monthly pay (₱)"
                    error={errors.max_monthly_pay}
                >
                    {(control) => (
                        <Input
                            {...control}
                            inputMode="decimal"
                            value={data.max_monthly_pay}
                            onChange={(event) =>
                                setData('max_monthly_pay', event.target.value)
                            }
                            required
                            maxLength={15}
                        />
                    )}
                </Field>
            </div>
            <CheckboxField
                id="is_active"
                label="Active"
                hint="You cannot choose an inactive grade for new positions."
                checked={data.is_active}
                onCheckedChange={(checked) => setData('is_active', checked)}
            />
        </SheetForm>
    );
}

SalaryGrades.layout = {
    breadcrumbs: [{ title: 'Salary Grades', href: index() }],
};
