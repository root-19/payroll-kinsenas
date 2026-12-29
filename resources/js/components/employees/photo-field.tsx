import { useEffect, useRef, useState } from 'react';
import { Field } from '@/components/data/field';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import { Button } from '@/components/ui/button';

export function PhotoField({
    name,
    savedUrl,
    file,
    removed,
    error,
    onChange,
}: {
    name: string;
    savedUrl: string | null;
    file: File | null;
    removed: boolean;
    error?: string;
    onChange: (file: File | null) => void;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const kept = removed ? null : savedUrl;
    const url = file ? preview : kept;

    useEffect(
        () => () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        },
        [preview],
    );

    const choose = (next: File | null) => {
        setPreview(next && URL.createObjectURL(next));
        onChange(next);

        if (!next && input.current) {
            input.current.value = '';
        }
    };

    return (
        <Field
            id="photo"
            label="Photo"
            optional
            error={error}
            hint="JPG, PNG or WebP, up to 1 MB."
            className="xl:col-span-2"
        >
            {(control) => (
                <div className="flex items-center gap-3">
                    <EmployeePhoto
                        name={name}
                        url={url}
                        className="size-14 text-base"
                    />
                    <div className="flex min-w-0 flex-wrap gap-2">
                        <input
                            {...control}
                            ref={input}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            className="peer sr-only"
                            onChange={(event) => {
                                const next = event.target.files?.[0];

                                if (next) {
                                    choose(next);
                                }
                            }}
                        />
                        <label
                            htmlFor="photo"
                            className="inline-flex h-9 cursor-pointer items-center rounded-md border border-input px-4 text-sm font-medium peer-focus-visible:ring-[3px] peer-focus-visible:ring-ring/50 hover:bg-accent"
                        >
                            {url ? 'Change photo' : 'Choose photo'}
                        </label>
                        {url && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => choose(null)}
                            >
                                Remove
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </Field>
    );
}
