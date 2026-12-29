import { Link, useForm } from '@inertiajs/react';
import type { ComponentProps, CSSProperties, ReactNode } from 'react';
import { useState } from 'react';
import type { FieldControlProps } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { edit as companyProfile } from '@/routes/company/profile';
import type { Preset, PresetValue } from '@/types/company';

export type PresetField = {
    key: string;
    label: string;
    /** Grid track of the column on wide screens. */
    width: string;
    /** Take the full width on phones instead of half. */
    wide?: boolean;
    /** Props for the default text input. */
    input?: ComponentProps<typeof Input>;
    /** Use another control than a text input. */
    render?: (
        control: FieldControlProps & { disabled: boolean },
        value: PresetValue,
        onChange: (value: PresetValue) => void,
    ) => ReactNode;
};

type Row = {
    key: string;
    selected: boolean;
    values: Record<string, PresetValue>;
};

/**
 * Suggested rows to edit, pick and save in one go. The first field names the
 * row. Nothing is stored before the user saves.
 */
export function PresetReview({
    label,
    presets,
    fields,
    url,
    businessType,
    note,
    isEmpty,
    onSaved,
    onCancel,
}: {
    /** Plural name in lower case, such as "departments". */
    label: string;
    presets: Preset[];
    fields: PresetField[];
    url: string;
    /** Leave out when the suggestions are the same for every business. */
    businessType?: string | null;
    note?: ReactNode | ((selected: Row['values'][]) => ReactNode);
    isEmpty: boolean;
    onSaved: () => void;
    onCancel: () => void;
}) {
    const form = useForm<{ rows: Row[] }>({
        rows: presets.map(({ key, selected, values }) => ({
            key,
            selected,
            values,
        })),
    });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;
    // The server numbers its errors by the rows that were sent.
    const [sentKeys, setSentKeys] = useState<string[]>([]);

    const selected = data.rows.filter((row) => row.selected);
    const hints = Object.fromEntries(
        presets.map(({ key, hint }) => [key, hint]),
    );
    const noteContent =
        typeof note === 'function'
            ? note(selected.map(({ values }) => values))
            : note;

    const change = (key: string, update: (row: Row) => Row) =>
        setData((current) => ({
            rows: current.rows.map((row) =>
                row.key === key ? update(row) : row,
            ),
        }));

    const errorsOf = (key: string): [field: string, message: string][] => {
        const prefix = `rows.${sentKeys.indexOf(key)}.`;

        return Object.entries(errors).flatMap(([name, message]) =>
            message && name.startsWith(prefix)
                ? [[name.slice(prefix.length).split('.')[0], message]]
                : [],
        );
    };

    form.transform((values) => ({
        rows: values.rows
            .filter((row) => row.selected)
            .map((row) => ({
                key: row.key,
                ...Object.fromEntries(
                    fields.map((field) => [field.key, row.values[field.key]]),
                ),
            })),
    }));

    return (
        <form
            noValidate
            aria-label={`Suggested ${label}`}
            className="@container rounded-lg border bg-card"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;

                setSentKeys(selected.map(({ key }) => key));
                form.post(url, {
                    preserveScroll: true,
                    onSuccess: onSaved,
                    onError: () => focusFirstError(element),
                });
            }}
        >
            <div className="grid gap-1 border-b px-4 py-4 text-sm text-muted-foreground">
                <p className="max-w-[90ch] text-foreground">
                    {businessType
                        ? `Suggested ${label} for your business type, ${businessType}.`
                        : `Suggested ${label}.`}{' '}
                    Edit the rows and clear the ones you do not need. Nothing is
                    saved until you press Save selected.
                </p>
                {businessType === null && (
                    <p>
                        <Link
                            href={companyProfile()}
                            className="underline underline-offset-4 hover:text-foreground"
                        >
                            Set your business type in Company Profile
                        </Link>{' '}
                        to get suggestions that fit it.
                    </p>
                )}
                {noteContent && (
                    <div className="max-w-[90ch]">{noteContent}</div>
                )}
                <InputError message={errors.rows} role="alert" />
            </div>

            <div
                style={
                    {
                        '--tracks': `1rem ${fields.map(({ width }) => width).join(' ')}`,
                    } as CSSProperties
                }
            >
                <div className="flex items-center gap-3 border-b px-4 py-2.5 text-sm font-medium text-muted-foreground @4xl:grid @4xl:grid-cols-(--tracks)">
                    <Checkbox
                        id="preset-all"
                        aria-label={`Select all ${label}`}
                        checked={selected.length === data.rows.length}
                        onCheckedChange={(checked) =>
                            setData((current) => ({
                                rows: current.rows.map((row) => ({
                                    ...row,
                                    selected: checked === true,
                                })),
                            }))
                        }
                    />
                    <label
                        htmlFor="preset-all"
                        className="@4xl:hidden"
                        aria-hidden="true"
                    >
                        Select all
                    </label>
                    {fields.map((field) => (
                        <span
                            key={field.key}
                            aria-hidden="true"
                            className="hidden @4xl:block"
                        >
                            {field.label}
                        </span>
                    ))}
                </div>

                <div className="divide-y">
                    {data.rows.map((row) => {
                        const name = String(row.values[fields[0].key] ?? '');
                        const rowErrors = errorsOf(row.key);
                        const otherErrors = rowErrors.filter(
                            ([key]) => !fields.some((f) => f.key === key),
                        );

                        return (
                            <div
                                key={row.key}
                                role="group"
                                aria-label={name}
                                className="relative grid grid-cols-2 gap-3 py-3 pr-4 pl-11 @4xl:grid-cols-(--tracks) @4xl:items-start @4xl:gap-x-3 @4xl:gap-y-1 @4xl:py-2 @4xl:pl-4"
                            >
                                <Checkbox
                                    aria-label={`Include ${name}`}
                                    className="absolute top-4 left-4 @4xl:static @4xl:mt-2.5"
                                    checked={row.selected}
                                    onCheckedChange={(checked) =>
                                        change(row.key, (current) => ({
                                            ...current,
                                            selected: checked === true,
                                        }))
                                    }
                                />
                                {fields.map((field) => {
                                    const id = `${row.key}-${field.key}`;
                                    const error = rowErrors.find(
                                        ([key]) => key === field.key,
                                    )?.[1];
                                    const control = {
                                        id,
                                        disabled: !row.selected,
                                        'aria-invalid': error
                                            ? (true as const)
                                            : undefined,
                                        'aria-describedby': error
                                            ? `${id}-error`
                                            : undefined,
                                    };
                                    const value = row.values[field.key];
                                    const onChange = (next: PresetValue) =>
                                        change(row.key, (current) => ({
                                            ...current,
                                            values: {
                                                ...current.values,
                                                [field.key]: next,
                                            },
                                        }));

                                    return (
                                        <div
                                            key={field.key}
                                            className={cn(
                                                'grid min-w-0 content-start gap-1.5',
                                                (field.wide ||
                                                    field === fields[0]) &&
                                                    'col-span-full @4xl:col-span-1',
                                            )}
                                        >
                                            <Label
                                                htmlFor={id}
                                                className="text-muted-foreground @4xl:sr-only"
                                            >
                                                {field.label}
                                            </Label>
                                            {field.render ? (
                                                field.render(
                                                    control,
                                                    value,
                                                    onChange,
                                                )
                                            ) : (
                                                <Input
                                                    {...control}
                                                    value={String(value ?? '')}
                                                    onChange={(event) =>
                                                        onChange(
                                                            event.target.value,
                                                        )
                                                    }
                                                    {...field.input}
                                                />
                                            )}
                                            <InputError
                                                id={`${id}-error`}
                                                message={error}
                                            />
                                        </div>
                                    );
                                })}
                                {otherErrors.map(([key, message]) => (
                                    <InputError
                                        key={key}
                                        message={message}
                                        className="col-span-full @4xl:col-start-2"
                                    />
                                ))}
                                {hints[row.key] && (
                                    <p className="col-span-full max-w-[90ch] text-sm text-muted-foreground @4xl:col-start-2">
                                        {hints[row.key]}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                </div>
            </div>

            <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-b-lg border-t bg-card px-4 py-3">
                <p aria-live="polite" className="text-sm text-muted-foreground">
                    {selected.length} of {data.rows.length} selected
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={onCancel}
                    >
                        {isEmpty ? 'Start blank' : 'Cancel'}
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing || selected.length === 0}
                    >
                        {processing && <Spinner />}
                        Save selected
                    </Button>
                </div>
            </div>
        </form>
    );
}
