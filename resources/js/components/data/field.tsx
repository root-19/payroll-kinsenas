import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { SelectOption } from '@/types';

export type FieldControlProps = {
    id: string;
    'aria-invalid': true | undefined;
    'aria-describedby': string | undefined;
};

const describedBy = (id: string, error?: string, hint?: ReactNode) =>
    [error && `${id}-error`, hint && `${id}-hint`].filter(Boolean).join(' ') ||
    undefined;

/** Label, control, hint and error. The child gets the props that tie them together. */
export function Field({
    id,
    label,
    error,
    hint,
    optional = false,
    className,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: ReactNode;
    optional?: boolean;
    className?: string;
    children: (props: FieldControlProps) => ReactNode;
}) {
    return (
        <div className={cn('grid content-start gap-1.5', className)}>
            <Label htmlFor={id}>
                {label}
                {optional && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (optional)
                    </span>
                )}
            </Label>
            {children({
                id,
                'aria-invalid': error ? true : undefined,
                'aria-describedby': describedBy(id, error, hint),
            })}
            <InputError id={`${id}-error`} message={error} />
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
        </div>
    );
}

/** A select for forms. Spread the props from Field onto it. */
export function SelectInput({
    options,
    value,
    onValueChange,
    placeholder = 'Choose one',
    disabled,
    className,
    ...control
}: Partial<FieldControlProps> & {
    options: SelectOption[];
    value: string;
    onValueChange: (value: string) => void;
    placeholder?: string;
    disabled?: boolean;
    className?: string;
    'aria-label'?: string;
}) {
    return (
        <Select value={value} onValueChange={onValueChange} disabled={disabled}>
            <SelectTrigger
                className={cn('w-full min-w-0', className)}
                {...control}
            >
                <SelectValue placeholder={placeholder}>
                    {/* Given here, as Radix sometimes leaves it blank at first. */}
                    <span className="block truncate">
                        {
                            options.find((option) => option.value === value)
                                ?.label
                        }
                    </span>
                </SelectValue>
            </SelectTrigger>
            <SelectContent className="max-h-72">
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export function CheckboxField({
    id,
    label,
    hint,
    checked,
    onCheckedChange,
    disabled,
}: {
    id: string;
    label: ReactNode;
    hint?: ReactNode;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <div className="flex items-start gap-3">
            <Checkbox
                id={id}
                className="mt-0.5"
                checked={checked}
                disabled={disabled}
                onCheckedChange={(value) => onCheckedChange(value === true)}
                aria-describedby={hint ? `${id}-hint` : undefined}
            />
            <div className="grid gap-1">
                <Label htmlFor={id} className="leading-5">
                    {label}
                </Label>
                {hint && (
                    <p
                        id={`${id}-hint`}
                        className="text-sm text-muted-foreground"
                    >
                        {hint}
                    </p>
                )}
            </div>
        </div>
    );
}
