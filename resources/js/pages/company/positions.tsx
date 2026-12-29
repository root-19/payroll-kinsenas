import { Head, Link, useForm } from '@inertiajs/react';
import { ListPlus, Plus } from 'lucide-react';
import PositionController from '@/actions/App/Http/Controllers/Company/PositionController';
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
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useListState } from '@/hooks/use-list-state';
import { usePresetReview } from '@/hooks/use-preset-review';
import { useRecordDialogs } from '@/hooks/use-record-dialogs';
import { formatPeso } from '@/lib/format';
import { index as departmentsIndex } from '@/routes/company/departments';
import { index } from '@/routes/company/positions';
import type { Preset } from '@/types/company';
import type { ListFilters, Paginated, SelectOption } from '@/types';

type Position = {
    id: number;
    title: string;
    department_id: number;
    department: string;
    salary_grade_id: number | null;
    salary_grade: string | null;
    is_active: boolean;
};

type Choice = { id: number; name: string; is_active: boolean };

type GradeChoice = Choice & {
    min_monthly_pay: string;
    max_monthly_pay: string;
};

type Props = {
    positions: Paginated<Position>;
    departments: Choice[];
    salaryGrades: GradeChoice[];
    presets: Preset[];
    /** Suggested ones the company lacks. Saving a position that uses one adds it. */
    newDepartments: Preset[];
    newSalaryGrades: Preset[];
    businessType: string | null;
    filters: ListFilters;
};

const NO_GRADE = 'none';

/** Same as PositionPresets::NEW_PREFIX on the server. */
const NEW_PREFIX = 'preset:';

const columns: Column<Position>[] = [
    {
        key: 'title',
        header: 'Title',
        sort: 'title',
        cell: ({ title }) => title,
    },
    {
        key: 'department',
        header: 'Department',
        cell: ({ department }) => department,
    },
    {
        key: 'grade',
        header: 'Salary grade',
        cell: ({ salary_grade }) =>
            salary_grade ?? <span className="text-muted-foreground">None</span>,
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ is_active }) => <StatusText active={is_active} />,
    },
];

export default function Positions({
    positions,
    departments,
    salaryGrades,
    presets,
    newDepartments,
    newSalaryGrades,
    businessType,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<Position>();
    const { form, deletion } = dialogs;
    const isEmpty = positions.total === 0 && !list.isFiltered;
    const review = usePresetReview(presets, isEmpty);
    const canAdd = departments.some((department) => department.is_active);
    const departmentOptions = presetOptions(departments, newDepartments);
    const gradeOptions = presetOptions(salaryGrades, newSalaryGrades);
    const presetFields: PresetField[] = [
        {
            key: 'title',
            label: 'Title',
            width: 'minmax(0,1fr)',
            input: { maxLength: 100 },
        },
        {
            key: 'department_id',
            label: 'Department',
            width: 'minmax(0,1fr)',
            wide: true,
            render: (control, value, onChange) => (
                <SelectInput
                    {...control}
                    value={String(value)}
                    onValueChange={onChange}
                    options={departmentOptions}
                />
            ),
        },
        {
            key: 'salary_grade_id',
            label: 'Salary grade',
            width: 'minmax(0,1fr)',
            wide: true,
            render: (control, value, onChange) => (
                <SelectInput
                    {...control}
                    value={value === null ? NO_GRADE : String(value)}
                    onValueChange={(next) =>
                        onChange(next === NO_GRADE ? null : next)
                    }
                    options={[
                        { value: NO_GRADE, label: 'No salary grade' },
                        ...gradeOptions,
                    ]}
                />
            ),
        },
    ];

    return (
        <>
            <Head title="Positions" />
            <Page
                title="Positions"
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
                            {canAdd && (
                                <Button type="button" onClick={dialogs.add}>
                                    <Plus />
                                    Add position
                                </Button>
                            )}
                        </>
                    )
                }
            >
                <RecordList
                    label="positions"
                    list={list}
                    records={positions}
                    columns={columns}
                    filters={[
                        {
                            key: 'department',
                            label: 'Department',
                            allLabel: 'All departments',
                            options: departments.map(({ id, name }) => ({
                                value: String(id),
                                label: name,
                            })),
                        },
                        statusFilter,
                    ]}
                    searchLabel="Search positions"
                    actions={(position) => (
                        <RowActions
                            name={position.title}
                            onEdit={() => dialogs.edit(position)}
                            onDelete={() => dialogs.askDelete(position)}
                        />
                    )}
                    isEmpty={isEmpty || review.isReviewing}
                    empty={
                        review.isReviewing ? (
                            <PresetReview
                                label="positions"
                                presets={presets}
                                fields={presetFields}
                                url={PositionController.storePresets.url()}
                                businessType={businessType}
                                note={(selected) => (
                                    <NewRecordsNote
                                        selected={selected}
                                        newDepartments={newDepartments}
                                        newSalaryGrades={newSalaryGrades}
                                    />
                                )}
                                isEmpty={isEmpty}
                                onSaved={review.saved}
                                onCancel={review.close}
                            />
                        ) : canAdd ? (
                            <EmptyState title="No positions yet">
                                Add the job titles in each department, such as
                                Cashier or Store Manager.
                            </EmptyState>
                        ) : (
                            <EmptyState
                                title="Add a department first"
                                actions={
                                    <Button asChild>
                                        <Link href={departmentsIndex()}>
                                            Go to Departments
                                        </Link>
                                    </Button>
                                }
                            >
                                Each position belongs to an active department,
                                and you have none.
                            </EmptyState>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit position' : 'Add position'}
            >
                <PositionForm
                    position={form.record}
                    departments={departments}
                    salaryGrades={salaryGrades}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={deletion.record.title}
                    url={PositionController.destroy.url(deletion.record.id)}
                />
            )}
        </>
    );
}

/** Active records by id, then the suggested ones the company lacks. */
const presetOptions = (items: Choice[], missing: Preset[]): SelectOption[] => [
    ...items
        .filter(({ is_active }) => is_active)
        .map(({ id, name }) => ({ value: String(id), label: name })),
    ...missing.map(({ key, values }) => ({
        value: `${NEW_PREFIX}${key}`,
        label: `${String(values.name)} (new)`,
    })),
];

/** Names what gets added along with the chosen positions. */
function NewRecordsNote({
    selected,
    newDepartments,
    newSalaryGrades,
}: {
    selected: Preset['values'][];
    newDepartments: Preset[];
    newSalaryGrades: Preset[];
}) {
    const names = (missing: Preset[], field: string) =>
        missing
            .filter(({ key }) =>
                selected.some(
                    (values) => values[field] === `${NEW_PREFIX}${key}`,
                ),
            )
            .map(({ values }) => String(values.name))
            .join(', ');
    const departments = names(newDepartments, 'department_id');
    const grades = names(newSalaryGrades, 'salary_grade_id');

    return (
        <>
            {departments && (
                <p>Saving also adds these departments: {departments}.</p>
            )}
            {grades && (
                <p>
                    Saving also adds these salary grades: {grades}. Check their
                    pay ranges in Salary Grades afterwards.
                </p>
            )}
        </>
    );
}

/** Active choices, plus the current one even if it is inactive now. */
const choices = <T extends Choice>(items: T[], currentId?: number | null) =>
    items.filter(({ id, is_active }) => is_active || id === currentId);

function PositionForm({
    position,
    departments,
    salaryGrades,
    onSaved,
}: {
    position: Position | null;
    departments: Choice[];
    salaryGrades: GradeChoice[];
    onSaved: () => void;
}) {
    const { data, setData, submit, transform, processing, errors } = useForm({
        title: position?.title ?? '',
        department_id: position ? String(position.department_id) : '',
        salary_grade_id: position?.salary_grade_id
            ? String(position.salary_grade_id)
            : NO_GRADE,
        is_active: position?.is_active ?? true,
    });

    transform((values) => ({
        ...values,
        salary_grade_id:
            values.salary_grade_id === NO_GRADE ? null : values.salary_grade_id,
    }));

    return (
        <SheetForm
            processing={processing}
            submitLabel={position ? 'Save changes' : 'Add position'}
            onSubmit={(form) =>
                submit(
                    position
                        ? PositionController.update(position.id)
                        : PositionController.store(),
                    {
                        preserveScroll: true,
                        onSuccess: onSaved,
                        onError: () => focusFirstError(form),
                    },
                )
            }
        >
            <Field id="title" label="Title" error={errors.title}>
                {(control) => (
                    <Input
                        {...control}
                        value={data.title}
                        onChange={(event) =>
                            setData('title', event.target.value)
                        }
                        required
                        maxLength={100}
                    />
                )}
            </Field>
            <Field
                id="department_id"
                label="Department"
                error={errors.department_id}
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.department_id}
                        onValueChange={(value) =>
                            setData('department_id', value)
                        }
                        options={choices(
                            departments,
                            position?.department_id,
                        ).map(({ id, name }) => ({
                            value: String(id),
                            label: name,
                        }))}
                    />
                )}
            </Field>
            <Field
                id="salary_grade_id"
                label="Salary grade"
                optional
                error={errors.salary_grade_id}
            >
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.salary_grade_id}
                        onValueChange={(value) =>
                            setData('salary_grade_id', value)
                        }
                        options={[
                            { value: NO_GRADE, label: 'No salary grade' },
                            ...choices(
                                salaryGrades,
                                position?.salary_grade_id,
                            ).map((grade) => ({
                                value: String(grade.id),
                                label: `${grade.name} (${formatPeso(Number(grade.min_monthly_pay))} to ${formatPeso(Number(grade.max_monthly_pay))})`,
                            })),
                        ]}
                    />
                )}
            </Field>
            <CheckboxField
                id="is_active"
                label="Active"
                hint="You cannot choose an inactive position for new employees."
                checked={data.is_active}
                onCheckedChange={(checked) => setData('is_active', checked)}
            />
        </SheetForm>
    );
}

Positions.layout = {
    breadcrumbs: [{ title: 'Positions', href: index() }],
};
