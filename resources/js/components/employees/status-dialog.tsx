import { useForm } from '@inertiajs/react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import { Field, SelectInput } from '@/components/data/field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { SelectOption } from '@/types';

type Props = {
    employee: { id: number; status: string; end_date: string | null };
    statuses: SelectOption[];
};

export function StatusDialog({
    open,
    onOpenChange,
    ...props
}: Props & { open: boolean; onOpenChange: (open: boolean) => void }) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Change status</DialogTitle>
                    <DialogDescription>
                        Employees who left keep their record. The list hides
                        them unless you filter by status.
                    </DialogDescription>
                </DialogHeader>
                <StatusForm {...props} onSaved={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}

function StatusForm({
    employee,
    statuses,
    onSaved,
}: Props & { onSaved: () => void }) {
    const { data, setData, submit, errors, processing } = useForm({
        status: employee.status,
        end_date: employee.end_date ?? '',
    });
    const hasLeft = data.status === 'resigned' || data.status === 'terminated';

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                submit(EmployeeController.updateStatus(employee.id), {
                    preserveScroll: true,
                    onSuccess: onSaved,
                });
            }}
        >
            <Field id="status" label="Employee status" error={errors.status}>
                {(control) => (
                    <SelectInput
                        {...control}
                        value={data.status}
                        onValueChange={(value) => setData('status', value)}
                        options={statuses}
                    />
                )}
            </Field>
            {hasLeft && (
                <Field
                    id="end_date"
                    label="Last day of work"
                    error={errors.end_date}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="date"
                            required
                            value={data.end_date}
                            onChange={(event) =>
                                setData('end_date', event.target.value)
                            }
                        />
                    )}
                </Field>
            )}
            <DialogFooter>
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Cancel
                    </Button>
                </DialogClose>
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    Save
                </Button>
            </DialogFooter>
        </form>
    );
}
