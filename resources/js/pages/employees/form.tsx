import { Head, Link, useForm } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import { Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { PhotoField } from '@/components/employees/photo-field';
import { Rates } from '@/components/employees/rates';
import { Section } from '@/components/employees/section';
import { WorkDaysDialog } from '@/components/employees/work-days-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { PROVINCES } from '@/content/provinces';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { BANKS } from '@/lib/banks';
import { formatPeso } from '@/lib/format';
import type { SalaryType } from '@/lib/pay-rates';
import {
    DAY_FACTORS,
    formatDays,
    gradeWarning,
    payRates,
    startingPay,
} from '@/lib/pay-rates';
import { index, show } from '@/routes/employees';
import type { PrivateNumbers, SelectOption } from '@/types';

const TEXT_FIELDS = [
    'employee_number',
    'first_name',
    'middle_name',
    'last_name',
    'suffix',
    'email',
    'phone',
    'address',
    'city',
    'province',
    'zip_code',
    'date_hired',
    'employment_status',
    'regularized_on',
    'status',
    'end_date',
    'salary_type',
    'basic_pay',
    'work_days_per_year',
    'bank_name',
    'bank_account_name',
] as const;

const NUMBER_FIELDS = [
    'tin',
    'sss_number',
    'philhealth_number',
    'pagibig_number',
    'bank_account_number',
] as const;

type TextField = (typeof TEXT_FIELDS)[number];
type NumberField = (typeof NUMBER_FIELDS)[number];

type Values = Partial<Record<TextField, string | null>> & {
    department_id: number | null;
    position_id: number | null;
};

type Employee = Values & {
    id: number;
    name: string;
    photo_url: string | null;
    numbers: PrivateNumbers;
};

type Position = {
    id: number;
    title: string;
    department_id: number;
    is_active: boolean;
    salary_grade: {
        name: string;
        min_monthly_pay: string;
        max_monthly_pay: string;
    } | null;
};

type Props = {
    employee: Employee | null;
    /** Starting values of a new employee. */
    defaults: Values | null;
    companyWorkDays: string;
    departments: { id: number; name: string; is_active: boolean }[];
    positions: Position[];
    employmentStatuses: SelectOption[];
    statuses: SelectOption[];
    salaryTypes: SelectOption[];
};

/** Null in a number field means "saved, and not opened for editing". */
type FormData = Record<TextField, string> &
    Record<NumberField, string | null> & {
        department_id: string;
        position_id: string;
        photo: File | null;
        remove_photo: boolean;
    };

/** Selects cannot hold an empty value. */
const NONE = 'none';
const OTHER = 'other';

const PAY_LABELS: Record<SalaryType, string> = {
    monthly: 'Basic salary per month',
    daily: 'Basic salary per day',
    hourly: 'Basic salary per hour',
};

/** The lowest pay in the position's salary grade, for the pay field. */
const suggestPay = (
    data: Pick<FormData, 'position_id' | 'salary_type' | 'work_days_per_year'>,
    positions: Position[],
    companyWorkDays: string,
): string => {
    const grade = positions.find(
        ({ id }) => String(id) === data.position_id,
    )?.salary_grade;

    return (
        (grade &&
            startingPay(
                data.salary_type as SalaryType,
                grade.min_monthly_pay,
                data.work_days_per_year || companyWorkDays,
            )) ??
        ''
    );
};

const initialData = ({
    employee,
    defaults,
    positions,
    companyWorkDays,
}: Props): FormData => {
    const values = employee ?? defaults;
    const data = {
        ...(Object.fromEntries(
            TEXT_FIELDS.map((field) => [field, values?.[field] ?? '']),
        ) as Record<TextField, string>),
        ...(Object.fromEntries(
            NUMBER_FIELDS.map((field) => [
                field,
                employee?.numbers[field] ? null : '',
            ]),
        ) as Record<NumberField, string | null>),
        work_days_per_year: employee?.work_days_per_year
            ? formatDays(employee.work_days_per_year)
            : '',
        department_id: String(values?.department_id ?? NONE),
        position_id: String(values?.position_id ?? NONE),
        photo: null,
        remove_photo: false,
    };

    return {
        ...data,
        basic_pay:
            data.basic_pay || suggestPay(data, positions, companyWorkDays),
    };
};

export default function EmployeeForm(props: Props) {
    const {
        employee,
        companyWorkDays,
        departments,
        positions,
        employmentStatuses,
        statuses,
        salaryTypes,
    } = props;
    const form = useForm<FormData>(initialData(props));
    const { data, setData, errors, processing } = form;
    const warning = useLeaveWarning(form.isDirty && !processing);
    const [loadingNumbers, setLoadingNumbers] = useState(false);
    const [otherDays, setOtherDays] = useState(
        data.work_days_per_year !== '' &&
            !DAY_FACTORS.some(({ days }) => days === data.work_days_per_year),
    );
    const [otherBank, setOtherBank] = useState(
        data.bank_name !== '' && !BANKS.includes(data.bank_name),
    );
    const addAnother = useRef(false);

    form.transform((values) => ({
        ...Object.fromEntries(
            // Saved numbers that were not opened are not sent at all.
            Object.entries(values).filter(
                ([key, value]) =>
                    value !== null ||
                    !NUMBER_FIELDS.includes(key as NumberField),
            ),
        ),
        department_id:
            values.department_id === NONE ? '' : values.department_id,
        position_id: values.position_id === NONE ? '' : values.position_id,
        add_another: addAnother.current,
    }));

    /** Changes the job or salary type. Pay typed by the user is left alone. */
    const update = (changes: Partial<FormData>) =>
        setData((current) => {
            const next = { ...current, ...changes };
            const isUntouched =
                current.basic_pay === '' ||
                (employee === null &&
                    current.basic_pay ===
                        suggestPay(current, positions, companyWorkDays));

            return isUntouched
                ? {
                      ...next,
                      basic_pay: suggestPay(next, positions, companyWorkDays),
                  }
                : next;
        });

    const editNumbers = async (focus: NumberField) => {
        if (!employee) {
            return;
        }

        setLoadingNumbers(true);

        try {
            const response = await fetch(
                EmployeeController.numbers.url(employee.id),
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const saved = (await response.json()) as PrivateNumbers;
            const opened = Object.fromEntries(
                NUMBER_FIELDS.filter((field) => data[field] === null).map(
                    (field) => [field, saved[field] ?? ''],
                ),
            ) as Partial<Record<NumberField, string>>;

            // Opening a number is not a change by itself.
            form.setDefaults(opened);
            setData((current) => ({ ...current, ...opened }));
            setTimeout(() => document.getElementById(focus)?.focus(), 50);
        } catch {
            toast.error('The saved numbers did not load. Try again.');
        } finally {
            setLoadingNumbers(false);
        }
    };

    const text = (
        field: TextField,
        label: string,
        options: ComponentProps<typeof Input> & {
            hint?: ReactNode;
            optional?: boolean;
            fieldClassName?: string;
        } = {},
    ) => {
        const { hint, optional, fieldClassName, ...input } = options;

        return (
            <Field
                id={field}
                label={label}
                optional={optional}
                error={errors[field]}
                hint={hint}
                className={fieldClassName}
            >
                {(control) => (
                    <Input
                        {...control}
                        value={data[field]}
                        onChange={(event) => setData(field, event.target.value)}
                        autoComplete="off"
                        {...input}
                    />
                )}
            </Field>
        );
    };

    const select = (
        field: 'employment_status' | 'status' | 'salary_type',
        label: string,
        options: SelectOption[],
    ) => (
        <Field id={field} label={label} error={errors[field]}>
            {(control) => (
                <SelectInput
                    {...control}
                    value={data[field]}
                    onValueChange={(value) => update({ [field]: value })}
                    options={options}
                />
            )}
        </Field>
    );

    const privateNumber = (
        field: NumberField,
        label: string,
        placeholder?: string,
    ) => (
        <Field id={field} label={label} error={errors[field]}>
            {(control) =>
                data[field] === null ? (
                    <div className="flex h-9 items-center justify-between gap-3 rounded-md border border-dashed pr-1 pl-3 text-sm">
                        <span className="tabular-nums">
                            {employee?.numbers[field]}
                        </span>
                        <Button
                            {...control}
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-7"
                            disabled={loadingNumbers}
                            aria-label={`Edit ${label}`}
                            onClick={() => void editNumbers(field)}
                        >
                            Edit
                        </Button>
                    </div>
                ) : (
                    <Input
                        {...control}
                        value={data[field]}
                        onChange={(event) => setData(field, event.target.value)}
                        inputMode="numeric"
                        maxLength={30}
                        placeholder={placeholder}
                        autoComplete="off"
                    />
                )
            }
        </Field>
    );

    const salaryType = data.salary_type as SalaryType;
    const rates = payRates(
        salaryType,
        data.basic_pay,
        data.work_days_per_year || companyWorkDays,
    );
    const position = positions.find(
        ({ id }) => String(id) === data.position_id,
    );
    const grade = position?.salary_grade;
    const outside = rates && grade ? gradeWarning(rates.monthly, grade) : null;
    const isSuggested =
        employee === null &&
        data.basic_pay !== '' &&
        data.basic_pay === suggestPay(data, positions, companyWorkDays);
    const hasLeft = data.status === 'resigned' || data.status === 'terminated';
    const title = employee ? `Edit ${employee.name}` : 'Add employee';

    return (
        <>
            <Head title={title} />
            <Page
                title={title}
                description={
                    employee
                        ? undefined
                        : 'Only the name and pay are needed today. The profile lists what is still missing for payroll.'
                }
            >
                <form
                    noValidate
                    className="rounded-lg border bg-card"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const element = event.currentTarget;
                        const { submitter } = event.nativeEvent as SubmitEvent;

                        addAnother.current =
                            submitter?.getAttribute('value') === 'another';
                        form.submit(
                            employee
                                ? EmployeeController.update(employee.id)
                                : EmployeeController.store(),
                            {
                                forceFormData: true,
                                // The next employee starts with a fresh form.
                                preserveState: 'errors',
                                onError: () => focusFirstError(element),
                            },
                        );
                    }}
                >
                    <Section title="Employee">
                        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                            {text('first_name', 'First name', {
                                maxLength: 100,
                                required: true,
                                autoFocus: employee === null,
                            })}
                            {text('middle_name', 'Middle name', {
                                maxLength: 100,
                                optional: true,
                            })}
                            {text('last_name', 'Last name', {
                                maxLength: 100,
                                required: true,
                            })}
                            {text('suffix', 'Suffix', {
                                maxLength: 10,
                                optional: true,
                                placeholder: 'Jr., Sr., III',
                            })}
                            {text('employee_number', 'Employee ID', {
                                maxLength: 30,
                                required: true,
                                fieldClassName: 'xl:col-span-2',
                                hint: employee
                                    ? undefined
                                    : 'The next one in order. You can change it.',
                            })}
                            <PhotoField
                                name={`${data.first_name} ${data.last_name}`}
                                savedUrl={employee?.photo_url ?? null}
                                file={data.photo}
                                removed={data.remove_photo}
                                error={errors.photo}
                                onChange={(photo) => {
                                    form.clearErrors('photo');
                                    setData((current) => ({
                                        ...current,
                                        photo,
                                        remove_photo: photo === null,
                                    }));
                                }}
                            />
                        </div>
                    </Section>

                    <Section title="Job">
                        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            <Field
                                id="department_id"
                                label="Department"
                                optional
                                error={errors.department_id}
                            >
                                {(control) => (
                                    <SelectInput
                                        {...control}
                                        value={data.department_id}
                                        onValueChange={(value) =>
                                            update({
                                                department_id: value,
                                                position_id: NONE,
                                            })
                                        }
                                        options={[
                                            { value: NONE, label: 'Not set' },
                                            ...departments
                                                .filter(
                                                    ({ id, is_active }) =>
                                                        is_active ||
                                                        id ===
                                                            employee?.department_id,
                                                )
                                                .map(({ id, name }) => ({
                                                    value: String(id),
                                                    label: name,
                                                })),
                                        ]}
                                    />
                                )}
                            </Field>
                            <Field
                                id="position_id"
                                label="Position"
                                optional
                                error={errors.position_id}
                                hint={
                                    data.department_id === NONE
                                        ? 'Choose a department first.'
                                        : undefined
                                }
                            >
                                {(control) => (
                                    <SelectInput
                                        {...control}
                                        value={data.position_id}
                                        disabled={data.department_id === NONE}
                                        onValueChange={(value) =>
                                            update({ position_id: value })
                                        }
                                        options={[
                                            { value: NONE, label: 'Not set' },
                                            ...positions
                                                .filter(
                                                    (item) =>
                                                        String(
                                                            item.department_id,
                                                        ) ===
                                                            data.department_id &&
                                                        (item.is_active ||
                                                            item.id ===
                                                                employee?.position_id),
                                                )
                                                .map((item) => ({
                                                    value: String(item.id),
                                                    label: item.title,
                                                })),
                                        ]}
                                    />
                                )}
                            </Field>
                            {text('date_hired', 'Date hired', {
                                type: 'date',
                                required: true,
                            })}
                            {select(
                                'employment_status',
                                'Employment status',
                                employmentStatuses,
                            )}
                            {data.employment_status === 'regular' &&
                                text('regularized_on', 'Regular since', {
                                    type: 'date',
                                    optional: true,
                                    hint: 'Used for leave. Without it, the date hired counts.',
                                })}
                            {select('status', 'Employee status', statuses)}
                            {hasLeft &&
                                text('end_date', 'Last day of work', {
                                    type: 'date',
                                    required: true,
                                })}
                        </div>
                    </Section>

                    <Section title="Salary">
                        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            {select('salary_type', 'Salary type', salaryTypes)}
                            {text('basic_pay', PAY_LABELS[salaryType], {
                                inputMode: 'decimal',
                                required: true,
                                placeholder: '0.00',
                                hint: grade && (
                                    <>
                                        {isSuggested &&
                                            `Filled in with the lowest pay in ${grade.name}. You can change it. `}
                                        {!isSuggested && `${grade.name}: `}
                                        {isSuggested && 'Range: '}
                                        {formatPeso(
                                            Number(grade.min_monthly_pay),
                                        )}{' '}
                                        to{' '}
                                        {formatPeso(
                                            Number(grade.max_monthly_pay),
                                        )}{' '}
                                        per month.
                                    </>
                                ),
                            })}
                            <Field
                                id={
                                    otherDays
                                        ? 'days_choice'
                                        : 'work_days_per_year'
                                }
                                label="Paid days per year"
                                error={
                                    otherDays
                                        ? undefined
                                        : errors.work_days_per_year
                                }
                                hint={
                                    <>
                                        Turns monthly pay into a daily rate.{' '}
                                        <WorkDaysDialog
                                            days={companyWorkDays}
                                        />
                                    </>
                                }
                            >
                                {(control) => (
                                    <SelectInput
                                        {...control}
                                        value={
                                            otherDays
                                                ? OTHER
                                                : data.work_days_per_year ||
                                                  NONE
                                        }
                                        onValueChange={(value) => {
                                            setOtherDays(value === OTHER);
                                            update({
                                                work_days_per_year: [
                                                    NONE,
                                                    OTHER,
                                                ].includes(value)
                                                    ? ''
                                                    : value,
                                            });
                                        }}
                                        options={[
                                            {
                                                value: NONE,
                                                label: `${formatDays(companyWorkDays)}, the company setting`,
                                            },
                                            ...DAY_FACTORS.map(
                                                ({ days, label }) => ({
                                                    value: days,
                                                    label: `${days}: ${label}`,
                                                }),
                                            ),
                                            {
                                                value: OTHER,
                                                label: 'Another number',
                                            },
                                        ]}
                                    />
                                )}
                            </Field>
                            {otherDays && (
                                <Field
                                    id="work_days_per_year"
                                    label="Paid days for this employee"
                                    error={errors.work_days_per_year}
                                    hint="From 200 to 400. Leave empty to use the company setting."
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            inputMode="decimal"
                                            value={data.work_days_per_year}
                                            onChange={(event) =>
                                                update({
                                                    work_days_per_year:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    )}
                                </Field>
                            )}
                        </div>
                        <div className="mt-5 border-t pt-4" aria-live="polite">
                            <Rates rates={rates} />
                            {outside && grade && (
                                <p className="mt-3 text-sm text-gold-ink">
                                    This pay is {outside} the {grade.name} range
                                    for {position.title}. You can still save it.
                                </p>
                            )}
                        </div>
                    </Section>

                    <Section title="Contact" note="All optional.">
                        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            {text('email', 'Email', {
                                type: 'email',
                                maxLength: 255,
                            })}
                            {text('phone', 'Phone', {
                                type: 'tel',
                                maxLength: 30,
                                placeholder: '09XX XXX XXXX',
                            })}
                            {text('address', 'Street address', {
                                maxLength: 255,
                                fieldClassName: 'sm:col-span-2 xl:col-span-3',
                                hint: 'Unit, building, street and barangay.',
                            })}
                            {text('city', 'City or municipality', {
                                maxLength: 100,
                            })}
                            {text('province', 'Province', {
                                maxLength: 100,
                                list: 'provinces',
                                hint: 'Type to search.',
                            })}
                            <datalist id="provinces">
                                {PROVINCES.map((province) => (
                                    <option key={province} value={province} />
                                ))}
                            </datalist>
                            {text('zip_code', 'ZIP code', {
                                maxLength: 4,
                                inputMode: 'numeric',
                            })}
                        </div>
                    </Section>

                    <Section
                        title="Government numbers"
                        note="Optional for now. Payroll needs them for remittances and tax forms."
                    >
                        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                            {privateNumber('tin', 'TIN', '000-000-000-000')}
                            {privateNumber(
                                'sss_number',
                                'SSS number',
                                '00-0000000-0',
                            )}
                            {privateNumber(
                                'philhealth_number',
                                'PhilHealth number',
                                '00-000000000-0',
                            )}
                            {privateNumber(
                                'pagibig_number',
                                'Pag-IBIG number',
                                '0000-0000-0000',
                            )}
                        </div>
                    </Section>

                    <Section
                        title="Bank account"
                        note="Leave empty if you pay in cash or by check."
                    >
                        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            <Field
                                id={otherBank ? 'bank_choice' : 'bank_name'}
                                label="Bank or e-wallet"
                                error={otherBank ? undefined : errors.bank_name}
                            >
                                {(control) => (
                                    <SelectInput
                                        {...control}
                                        value={
                                            otherBank
                                                ? OTHER
                                                : data.bank_name || NONE
                                        }
                                        onValueChange={(value) => {
                                            setOtherBank(value === OTHER);
                                            setData(
                                                'bank_name',
                                                [NONE, OTHER].includes(value)
                                                    ? ''
                                                    : value,
                                            );
                                        }}
                                        options={[
                                            { value: NONE, label: 'Not set' },
                                            ...BANKS.map((bank) => ({
                                                value: bank,
                                                label: bank,
                                            })),
                                            { value: OTHER, label: 'Other' },
                                        ]}
                                    />
                                )}
                            </Field>
                            {otherBank &&
                                text('bank_name', 'Bank name', {
                                    maxLength: 100,
                                })}
                            {text('bank_account_name', 'Account name', {
                                maxLength: 150,
                            })}
                            {privateNumber(
                                'bank_account_number',
                                'Account number',
                            )}
                        </div>
                    </Section>

                    {/* Kept to the left, because messages appear on the right. */}
                    <div className="bottom-0 z-10 flex flex-wrap gap-2 rounded-b-lg border-t bg-card px-5 py-4 sm:sticky lg:pl-[17.25rem]">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {employee ? 'Save changes' : 'Save'}
                        </Button>
                        {!employee && (
                            <Button
                                type="submit"
                                value="another"
                                variant="outline"
                                disabled={processing}
                            >
                                Save and add another
                            </Button>
                        )}
                        <Button asChild variant="ghost">
                            <Link href={employee ? show(employee.id) : index()}>
                                Cancel
                            </Link>
                        </Button>
                    </div>
                </form>
            </Page>

            <Dialog
                open={warning.target !== null}
                onOpenChange={(open) => !open && warning.stay()}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Leave without saving?</DialogTitle>
                        <DialogDescription>
                            Your changes on this page will be lost.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={warning.leave}
                        >
                            Leave
                        </Button>
                        <Button type="button" onClick={warning.stay}>
                            Keep editing
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

EmployeeForm.layout = {
    breadcrumbs: [{ title: 'Employees', href: index() }],
};
