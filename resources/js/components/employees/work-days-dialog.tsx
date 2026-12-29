import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import { Field } from '@/components/data/field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { DAY_FACTORS, formatDays } from '@/lib/pay-rates';

/** The company setting that turns a monthly pay into a daily rate. */
export function WorkDaysDialog({ days }: { days: string }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <button
                    type="button"
                    className="rounded text-foreground underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    Change company setting
                </button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Paid days per year</DialogTitle>
                    <DialogDescription>
                        Daily rate = monthly pay × 12 ÷ paid days. A change here
                        updates the rates of every employee who does not have
                        their own number.
                    </DialogDescription>
                </DialogHeader>
                <WorkDaysForm
                    days={formatDays(days)}
                    onSaved={() => setOpen(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function WorkDaysForm({
    days,
    onSaved,
}: {
    days: string;
    onSaved: () => void;
}) {
    const { data, setData, submit, errors, processing } = useForm({
        work_days_per_year: days,
    });
    const [other, setOther] = useState(
        !DAY_FACTORS.some((factor) => factor.days === days),
    );

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                // React passes this event on to the employee form around it.
                event.stopPropagation();
                submit(EmployeeController.updateWorkDays(), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: onSaved,
                });
            }}
        >
            <fieldset className="grid gap-1">
                <legend className="sr-only">Paid days per year</legend>
                {DAY_FACTORS.map((factor) => (
                    <Choice
                        key={factor.days}
                        checked={
                            !other && data.work_days_per_year === factor.days
                        }
                        onChoose={() => {
                            setOther(false);
                            setData('work_days_per_year', factor.days);
                        }}
                    >
                        <span className="w-8 font-medium tabular-nums">
                            {factor.days}
                        </span>
                        {factor.label}
                    </Choice>
                ))}
                <Choice checked={other} onChoose={() => setOther(true)}>
                    Another number
                </Choice>
            </fieldset>
            {other && (
                <Field
                    id="company_work_days"
                    label="Paid days per year"
                    error={errors.work_days_per_year}
                >
                    {(control) => (
                        <Input
                            {...control}
                            inputMode="decimal"
                            className="w-32"
                            value={data.work_days_per_year}
                            onChange={(event) =>
                                setData(
                                    'work_days_per_year',
                                    event.target.value,
                                )
                            }
                        />
                    )}
                </Field>
            )}
            <p className="text-sm text-muted-foreground">
                261, 313 and 365 are guides from the 2024 DOLE handbook on
                statutory benefits. If your employment contracts set another
                number, use that.
            </p>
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

function Choice({
    checked,
    onChoose,
    children,
}: {
    checked: boolean;
    onChoose: () => void;
    children: ReactNode;
}) {
    return (
        <label className="flex cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-sm hover:bg-muted/50">
            <input
                type="radio"
                name="factor"
                checked={checked}
                onChange={onChoose}
                className="size-4 accent-foreground"
            />
            {children}
        </label>
    );
}
