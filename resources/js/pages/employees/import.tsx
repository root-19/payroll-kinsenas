import { Head, router, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import EmployeeImportController from '@/actions/App/Http/Controllers/Employees/EmployeeImportController';
import { Field } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/employees';
import { show as importPage } from '@/routes/employees/import';

type Row = {
    line: number;
    employee_number: string;
    name: string;
    errors: { column: string; message: string }[];
};

type Preview = {
    file: string;
    validCount: number;
    invalid: Row[];
    /** The first rows only. */
    valid: Row[];
};

export default function ImportEmployees({
    maxRows,
    preview,
}: {
    maxRows: number;
    preview: Preview | null;
}) {
    return (
        <>
            <Head title="Import employees" />
            <Page title="Import employees">
                {preview ? (
                    <Check preview={preview} />
                ) : (
                    <Upload maxRows={maxRows} />
                )}
            </Page>
        </>
    );
}

function Upload({ maxRows }: { maxRows: number }) {
    const { data, setData, submit, errors, processing, clearErrors } = useForm<{
        file: File | null;
    }>({ file: null });

    return (
        <div className="grid gap-5 lg:grid-cols-2">
            <section className="rounded-lg border bg-card p-5">
                <h2 className="font-medium">1. Fill in the template</h2>
                <p className="mt-1 max-w-[65ch] text-sm text-muted-foreground">
                    The second sheet lists the accepted values, with your own
                    departments and positions. Add any missing department or
                    position in Company Setup first. The example row is skipped,
                    so you can leave it in.
                </p>
                <Button asChild variant="outline" className="mt-4">
                    <a href={EmployeeImportController.template.url()} download>
                        <Download />
                        Download template
                    </a>
                </Button>
            </section>
            <section className="rounded-lg border bg-card p-5">
                <h2 className="font-medium">2. Check your file</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    You see the result for every row before anything is saved.
                </p>
                <form
                    noValidate
                    className="mt-4 grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const element = event.currentTarget;

                        submit(EmployeeImportController.store(), {
                            forceFormData: true,
                            onError: () => focusFirstError(element),
                        });
                    }}
                >
                    <Field
                        id="file"
                        label="File"
                        error={errors.file}
                        hint={`Excel (.xlsx) or CSV, up to ${maxRows} employees and 1 MB.`}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="file"
                                accept=".xlsx,.csv"
                                className="cursor-pointer file:mr-3 file:cursor-pointer"
                                onChange={(event) => {
                                    clearErrors('file');
                                    setData(
                                        'file',
                                        event.target.files?.[0] ?? null,
                                    );
                                }}
                            />
                        )}
                    </Field>
                    <Button
                        type="submit"
                        className="justify-self-start"
                        disabled={processing || !data.file}
                    >
                        {processing && <Spinner />}
                        Check file
                    </Button>
                </form>
            </section>
        </div>
    );
}

function Check({ preview }: { preview: Preview }) {
    const { file, validCount, invalid, valid } = preview;
    const [busy, setBusy] = useState<'import' | 'cancel' | null>(null);
    const hasErrors = invalid.length > 0;
    const total = validCount + invalid.length;
    const people = validCount === 1 ? '1 employee' : `${validCount} employees`;

    const options = (action: 'import' | 'cancel') => ({
        onStart: () => setBusy(action),
        onFinish: () => setBusy(null),
    });

    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border bg-card px-5 py-4">
                <div>
                    <h2 className="font-medium wrap-anywhere">
                        {hasErrors
                            ? `${file}: ${invalid.length} of ${total} ${total === 1 ? 'row has' : 'rows have'} errors`
                            : `${file}: ${people} ready to import`}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {hasErrors
                            ? 'Nothing has been saved. Correct these rows in your file, then upload it again.'
                            : 'No errors found. Nothing is saved until you import.'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy !== null}
                        onClick={() =>
                            router.delete(
                                EmployeeImportController.destroy.url(),
                                options('cancel'),
                            )
                        }
                    >
                        {busy === 'cancel' && <Spinner />}
                        {hasErrors ? 'Upload another file' : 'Cancel'}
                    </Button>
                    {!hasErrors && (
                        <Button
                            type="button"
                            disabled={busy !== null}
                            onClick={() =>
                                router.post(
                                    EmployeeImportController.confirm.url(),
                                    {},
                                    options('import'),
                                )
                            }
                        >
                            {busy === 'import' && <Spinner />}
                            Import {people}
                        </Button>
                    )}
                </div>
            </div>

            {hasErrors ? (
                <Table headers={['Row', 'Employee', 'What to fix']}>
                    {invalid.map((row) => (
                        <tr key={row.line} className="align-top">
                            <td className="px-4 py-3 tabular-nums">
                                {row.line}
                            </td>
                            <td className="px-4 py-3 wrap-anywhere">
                                {row.name || row.employee_number}
                            </td>
                            <td className="w-3/5 px-4 py-3">
                                <ul className="grid gap-1.5">
                                    {row.errors.map((error) => (
                                        <li key={error.column}>
                                            <span className="font-medium">
                                                {error.column}:
                                            </span>{' '}
                                            {error.message}
                                        </li>
                                    ))}
                                </ul>
                            </td>
                        </tr>
                    ))}
                </Table>
            ) : (
                <>
                    <Table headers={['Row', 'Employee ID', 'Name']}>
                        {valid.map((row) => (
                            <tr key={row.line}>
                                <td className="px-4 py-2.5 tabular-nums">
                                    {row.line}
                                </td>
                                <td className="px-4 py-2.5 tabular-nums">
                                    {row.employee_number}
                                </td>
                                <td className="w-3/5 px-4 py-2.5 wrap-anywhere">
                                    {row.name}
                                </td>
                            </tr>
                        ))}
                    </Table>
                    {validCount > valid.length && (
                        <p className="text-sm text-muted-foreground">
                            Showing the first {valid.length} rows.{' '}
                            {validCount - valid.length} more passed the check.
                        </p>
                    )}
                </>
            )}
        </>
    );
}

function Table({
    headers,
    children,
}: {
    headers: string[];
    children: ReactNode;
}) {
    return (
        <div className="overflow-x-auto rounded-lg border bg-card">
            <table className="w-full text-sm">
                <thead className="border-b text-left text-muted-foreground">
                    <tr>
                        {headers.map((header) => (
                            <th
                                key={header}
                                scope="col"
                                className="px-4 py-2.5 font-medium"
                            >
                                {header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">{children}</tbody>
            </table>
        </div>
    );
}

ImportEmployees.layout = {
    breadcrumbs: [
        { title: 'Employees', href: index() },
        { title: 'Import', href: importPage() },
    ],
};
