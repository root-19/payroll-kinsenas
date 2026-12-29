import { Head, Link, useForm } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { Field } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { PhotoField } from '@/components/employees/photo-field';
import { Section } from '@/components/employees/section';
import PasswordInput from '@/components/password-input';
import { Detail, Details } from '@/components/portal/details';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { PROVINCES } from '@/content/provinces';
import { formatDate } from '@/lib/dates';
import { email as emailRoute, update } from '@/routes/portal/profile';
import { edit as security } from '@/routes/security';
import type { PrivateNumbers } from '@/types';

type Contact = {
    phone: string | null;
    email: string | null;
    address: string | null;
    city: string | null;
    province: string | null;
    zip_code: string | null;
};

type Props = {
    employee: Contact & {
        employee_number: string;
        name: string;
        photo_url: string | null;
        department: string | null;
        position: string | null;
        date_hired: string;
        employment_status: string;
        bank_name: string | null;
        numbers: PrivateNumbers;
    };
    loginEmail: string;
};

export default function PortalProfile({ employee, loginEmail }: Props) {
    const { numbers } = employee;

    return (
        <>
            <Head title="Profile" />
            <Page title="Profile">
                <div className="grid items-start gap-5 xl:grid-cols-2">
                    <div className="grid gap-5">
                        <ContactForm
                            // Starts again from what was saved.
                            key={employee.photo_url ?? ''}
                            employee={employee}
                        />
                        <SignInForm email={loginEmail} />
                    </div>
                    <div className="rounded-lg border bg-card">
                        <Section
                            title="Work"
                            note="Only your company can change these. If something is wrong, ask your HR contact."
                        >
                            <Details>
                                <Detail label="Name">{employee.name}</Detail>
                                <Detail label="Employee ID">
                                    {employee.employee_number}
                                </Detail>
                                <Detail label="Position">
                                    {employee.position}
                                </Detail>
                                <Detail label="Department">
                                    {employee.department}
                                </Detail>
                                <Detail label="Employment status">
                                    {employee.employment_status}
                                </Detail>
                                <Detail label="Date hired">
                                    {formatDate(employee.date_hired)}
                                </Detail>
                            </Details>
                        </Section>
                        <Section
                            title="Government and bank"
                            note="Only the last digits are shown. Ask your HR contact to change them."
                        >
                            <Details>
                                <Detail label="TIN">{numbers.tin}</Detail>
                                <Detail label="SSS number">
                                    {numbers.sss_number}
                                </Detail>
                                <Detail label="PhilHealth number">
                                    {numbers.philhealth_number}
                                </Detail>
                                <Detail label="Pag-IBIG number">
                                    {numbers.pagibig_number}
                                </Detail>
                                <Detail label="Bank or e-wallet">
                                    {employee.bank_name}
                                </Detail>
                                <Detail label="Account number">
                                    {numbers.bank_account_number}
                                </Detail>
                            </Details>
                        </Section>
                    </div>
                </div>
            </Page>
        </>
    );
}

function ContactForm({ employee }: { employee: Props['employee'] }) {
    const form = useForm({
        phone: employee.phone ?? '',
        email: employee.email ?? '',
        address: employee.address ?? '',
        city: employee.city ?? '',
        province: employee.province ?? '',
        zip_code: employee.zip_code ?? '',
        photo: null as File | null,
        remove_photo: false,
    });
    const { data, errors, processing } = form;

    const text = (
        name: keyof Contact,
        label: string,
        { className, ...input }: ComponentProps<'input'> = {},
    ) => (
        <Field
            id={name}
            label={label}
            optional
            error={errors[name]}
            className={className}
        >
            {(control) => (
                <Input
                    {...control}
                    {...input}
                    value={data[name]}
                    onChange={(event) => {
                        form.clearErrors(name);
                        form.setData(name, event.target.value);
                    }}
                />
            )}
        </Field>
    );

    return (
        <form
            noValidate
            className="rounded-lg border bg-card"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;

                form.post(update.url(), {
                    forceFormData: true,
                    preserveScroll: true,
                    onError: () => focusFirstError(element),
                });
            }}
        >
            <Section title="Contact" note="Your company sees these too.">
                <div className="grid gap-5 sm:grid-cols-2">
                    <PhotoField
                        name={employee.name}
                        savedUrl={employee.photo_url}
                        file={data.photo}
                        removed={data.remove_photo}
                        error={errors.photo}
                        onChange={(photo) => {
                            form.clearErrors('photo');
                            form.setData((current) => ({
                                ...current,
                                photo,
                                remove_photo: photo === null,
                            }));
                        }}
                    />
                    {text('phone', 'Phone', {
                        type: 'tel',
                        maxLength: 30,
                        autoComplete: 'tel',
                        className: 'sm:col-start-1',
                    })}
                    {text('email', 'Contact email', {
                        type: 'email',
                        maxLength: 255,
                        autoComplete: 'email',
                    })}
                    {text('address', 'Street address', {
                        maxLength: 255,
                        autoComplete: 'street-address',
                        className: 'sm:col-span-2',
                    })}
                    {text('city', 'City or municipality', {
                        maxLength: 100,
                        className: 'sm:col-span-2',
                    })}
                    {text('province', 'Province', {
                        maxLength: 100,
                        list: 'provinces',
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
                <Button type="submit" className="mt-5" disabled={processing}>
                    {processing && <Spinner />}
                    Save contact details
                </Button>
            </Section>
        </form>
    );
}

function SignInForm({ email }: { email: string }) {
    const form = useForm({ login_email: email, current_password: '' });
    const { data, errors, processing } = form;

    return (
        <form
            noValidate
            className="rounded-lg border bg-card"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;

                form.put(emailRoute.url(), {
                    preserveScroll: true,
                    onSuccess: () => form.reset('current_password'),
                    onError: () => focusFirstError(element),
                });
            }}
        >
            <Section
                title="Sign-in email"
                note={
                    <>
                        You log in with this email. It can differ from your
                        contact email. To change your password, open{' '}
                        <Link
                            href={security()}
                            className="underline underline-offset-4 hover:text-foreground"
                        >
                            Password and security
                        </Link>
                        .
                    </>
                }
            >
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field
                        id="login_email"
                        label="Sign-in email"
                        error={errors.login_email}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="email"
                                required
                                maxLength={255}
                                autoComplete="username"
                                value={data.login_email}
                                onChange={(event) =>
                                    form.setData(
                                        'login_email',
                                        event.target.value,
                                    )
                                }
                            />
                        )}
                    </Field>
                    <Field
                        id="current_password"
                        label="Current password"
                        error={errors.current_password}
                    >
                        {(control) => (
                            <PasswordInput
                                {...control}
                                required
                                autoComplete="current-password"
                                value={data.current_password}
                                onChange={(event) =>
                                    form.setData(
                                        'current_password',
                                        event.target.value,
                                    )
                                }
                            />
                        )}
                    </Field>
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    className="mt-5"
                    disabled={processing || data.login_email === email}
                >
                    {processing && <Spinner />}
                    Change sign-in email
                </Button>
            </Section>
        </form>
    );
}
