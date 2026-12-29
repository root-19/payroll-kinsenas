import { Head, useForm } from '@inertiajs/react';
import { ListPlus, Plus } from 'lucide-react';
import DepartmentController from '@/actions/App/Http/Controllers/Company/DepartmentController';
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
import { index } from '@/routes/company/departments';
import type { Preset } from '@/types/company';
import type { ListFilters, Paginated } from '@/types';

type Department = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    is_active: boolean;
    positions_count: number;
};

type Props = {
    departments: Paginated<Department>;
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
    { key: 'code', label: 'Code', width: '12rem', input: { maxLength: 20 } },
];

const columns: Column<Department>[] = [
    { key: 'name', header: 'Name', sort: 'name', cell: ({ name }) => name },
    { key: 'code', header: 'Code', sort: 'code', cell: ({ code }) => code },
    {
        key: 'description',
        header: 'Description',
        cell: ({ description }) => description,
        hideOnPhone: true,
        className: 'max-w-[40ch] text-muted-foreground',
    },
    {
        key: 'positions',
        header: 'Positions',
        sort: 'positions_count',
        align: 'right',
        cell: ({ positions_count }) => positions_count,
    },
    {
        key: 'status',
        header: 'Status',
        cell: ({ is_active }) => <StatusText active={is_active} />,
    },
];

export default function Departments({
    departments,
    presets,
    businessType,
    filters,
}: Props) {
    const list = useListState(filters);
    const dialogs = useRecordDialogs<Department>();
    const { form, deletion } = dialogs;
    const isEmpty = departments.total === 0 && !list.isFiltered;
    const review = usePresetReview(presets, isEmpty);

    return (
        <>
            <Head title="Departments" />
            <Page
                title="Departments"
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
                                Add department
                            </Button>
                        </>
                    )
                }
            >
                <RecordList
                    label="departments"
                    list={list}
                    records={departments}
                    columns={columns}
                    filters={[statusFilter]}
                    searchLabel="Search departments"
                    actions={(department) => (
                        <RowActions
                            name={department.name}
                            onEdit={() => dialogs.edit(department)}
                            onDelete={() => dialogs.askDelete(department)}
                        />
                    )}
                    isEmpty={isEmpty || review.isReviewing}
                    empty={
                        review.isReviewing ? (
                            <PresetReview
                                label="departments"
                                presets={presets}
                                fields={presetFields}
                                url={DepartmentController.storePresets.url()}
                                businessType={businessType}
                                isEmpty={isEmpty}
                                onSaved={review.saved}
                                onCancel={review.close}
                            />
                        ) : (
                            <EmptyState title="No departments yet">
                                Add the teams in your company, such as Sales or
                                Finance. Each position belongs to one.
                            </EmptyState>
                        )
                    }
                />
            </Page>

            <FormSheet
                open={form.open}
                onOpenChange={dialogs.setFormOpen}
                title={form.record ? 'Edit department' : 'Add department'}
            >
                <DepartmentForm
                    department={form.record}
                    onSaved={() => dialogs.setFormOpen(false)}
                />
            </FormSheet>

            {deletion.record && (
                <ConfirmDelete
                    open={deletion.open}
                    onOpenChange={dialogs.setDeletionOpen}
                    name={deletion.record.name}
                    url={DepartmentController.destroy.url(deletion.record.id)}
                />
            )}
        </>
    );
}

function DepartmentForm({
    department,
    onSaved,
}: {
    department: Department | null;
    onSaved: () => void;
}) {
    const { data, setData, submit, processing, errors } = useForm({
        name: department?.name ?? '',
        code: department?.code ?? '',
        description: department?.description ?? '',
        is_active: department?.is_active ?? true,
    });

    return (
        <SheetForm
            processing={processing}
            submitLabel={department ? 'Save changes' : 'Add department'}
            onSubmit={(form) =>
                submit(
                    department
                        ? DepartmentController.update(department.id)
                        : DepartmentController.store(),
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
            <Field
                id="code"
                label="Code"
                optional
                error={errors.code}
                hint="A short form for reports, such as FIN."
            >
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
            <Field
                id="description"
                label="Description"
                optional
                error={errors.description}
            >
                {(control) => (
                    <Input
                        {...control}
                        value={data.description}
                        onChange={(event) =>
                            setData('description', event.target.value)
                        }
                        maxLength={500}
                    />
                )}
            </Field>
            <CheckboxField
                id="is_active"
                label="Active"
                hint="You cannot choose an inactive department for new positions."
                checked={data.is_active}
                onCheckedChange={(checked) => setData('is_active', checked)}
            />
        </SheetForm>
    );
}

Departments.layout = {
    breadcrumbs: [{ title: 'Departments', href: index() }],
};
