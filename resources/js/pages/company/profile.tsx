import { Head, useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import CompanyProfileController from '@/actions/App/Http/Controllers/Company/CompanyProfileController';
import { Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { PROVINCES } from '@/content/provinces';
import { edit } from '@/routes/company/profile';
import type { SelectOption } from '@/types';

const TEXT_FIELDS = [
    'name',
    'trade_name',
    'tin',
    'sss_number',
    'philhealth_number',
    'pagibig_number',
    'address',
    'city',
    'province',
    'zip_code',
    'email',
    'phone',
] as const;

type TextField = (typeof TEXT_FIELDS)[number];

type Profile = Record<TextField, string | null> & {
    business_type: string | null;
    logo_url: string | null;
};

type FormData = Record<TextField, string> & {
    business_type: string;
    logo: File | null;
    remove_logo: boolean;
};

const formData = (profile: Profile | null, accountEmail: string): FormData => ({
    ...(Object.fromEntries(
        TEXT_FIELDS.map((field) => [field, profile?.[field] ?? '']),
    ) as Record<TextField, string>),
    // A new company starts with the email of the account.
    email: profile ? (profile.email ?? '') : accountEmail,
    business_type: profile?.business_type ?? '',
    logo: null,
    remove_logo: false,
});

export default function CompanyProfile({
    profile,
    accountEmail,
    businessTypes,
}: {
    profile: Profile | null;
    accountEmail: string;
    businessTypes: SelectOption[];
}) {
    const form = useForm<FormData>(formData(profile, accountEmail));
    const { data, setData, errors, processing } = form;
    const fileInput = useRef<HTMLInputElement>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const logo = preview ?? (data.remove_logo ? null : profile?.logo_url);

    useEffect(
        () => () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        },
        [preview],
    );

    const chooseLogo = (file: File | null) => {
        setPreview(file ? URL.createObjectURL(file) : null);
        setData({ ...data, logo: file, remove_logo: file === null });
        form.clearErrors('logo');

        if (file === null && fileInput.current) {
            fileInput.current.value = '';
        }
    };

    const textField = (
        field: TextField,
        label: string,
        props: React.ComponentProps<typeof Input> & {
            hint?: string;
            fieldClassName?: string;
        } = {},
    ) => {
        const { hint, fieldClassName, ...input } = props;

        return (
            <Field
                id={field}
                label={label}
                error={errors[field]}
                hint={hint}
                className={fieldClassName}
            >
                {(control) => (
                    <Input
                        {...control}
                        value={data[field]}
                        onChange={(event) => setData(field, event.target.value)}
                        {...input}
                    />
                )}
            </Field>
        );
    };

    return (
        <>
            <Head title="Company Profile" />
            <Page
                title="Company Profile"
                description={
                    profile
                        ? 'Only the company name is required.'
                        : 'Save your company profile to start. Departments, positions and the other setup pages open after that. Only the company name is required, and you can fill in the rest later.'
                }
            >
                <form
                    noValidate
                    className="rounded-lg border bg-card"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const element = event.currentTarget;

                        form.submit(CompanyProfileController.update(), {
                            preserveScroll: true,
                            forceFormData: true,
                            onSuccess: () => {
                                setPreview(null);
                                form.setData((current) => ({
                                    ...current,
                                    logo: null,
                                    remove_logo: false,
                                }));

                                if (fileInput.current) {
                                    fileInput.current.value = '';
                                }
                            },
                            onError: () => focusFirstError(element),
                        });
                    }}
                >
                    <Section title="Company">
                        {textField('name', 'Registered name', {
                            required: true,
                            maxLength: 150,
                            autoComplete: 'organization',
                        })}
                        {textField('trade_name', 'Trade name', {
                            maxLength: 150,
                            hint: 'If customers know you by another name.',
                        })}
                        <Field
                            id="business_type"
                            label="Business type"
                            error={errors.business_type}
                            hint="Decides which departments, positions and work shifts are suggested."
                        >
                            {(control) => (
                                <SelectInput
                                    {...control}
                                    value={data.business_type}
                                    onValueChange={(value) =>
                                        setData('business_type', value)
                                    }
                                    options={businessTypes}
                                />
                            )}
                        </Field>
                        <Field
                            id="logo"
                            label="Logo"
                            error={errors.logo}
                            hint="JPG, PNG or WebP, up to 1 MB."
                        >
                            {(control) => (
                                <div className="flex items-center gap-3">
                                    <div className="grid size-14 shrink-0 place-items-center overflow-hidden rounded-md border bg-white">
                                        {logo ? (
                                            <img
                                                src={logo}
                                                alt="Company logo"
                                                className="size-full object-contain"
                                            />
                                        ) : (
                                            <Building2
                                                className="size-5 text-neutral-400"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </div>
                                    <div className="flex min-w-0 flex-wrap gap-2">
                                        <input
                                            {...control}
                                            ref={fileInput}
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            className="peer sr-only"
                                            onChange={(event) => {
                                                const file =
                                                    event.target.files?.[0];

                                                if (file) {
                                                    chooseLogo(file);
                                                }
                                            }}
                                        />
                                        <label
                                            htmlFor="logo"
                                            className="inline-flex h-9 cursor-pointer items-center rounded-md border border-input px-4 text-sm font-medium peer-focus-visible:ring-[3px] peer-focus-visible:ring-ring/50 hover:bg-accent"
                                        >
                                            {logo ? 'Change' : 'Choose file'}
                                        </label>
                                        {logo && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={() => chooseLogo(null)}
                                            >
                                                Remove
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            )}
                        </Field>
                    </Section>

                    <Section
                        title="Government numbers"
                        note="Your employer numbers, for remittances and tax forms."
                    >
                        {textField('tin', 'TIN', {
                            maxLength: 25,
                            placeholder: '000-000-000-00000',
                        })}
                        {textField('sss_number', 'SSS employer number', {
                            maxLength: 25,
                            placeholder: '00-0000000-0',
                        })}
                        {textField(
                            'philhealth_number',
                            'PhilHealth employer number',
                            { maxLength: 25, placeholder: '00-000000000-0' },
                        )}
                        {textField(
                            'pagibig_number',
                            'Pag-IBIG employer number',
                            { maxLength: 25, placeholder: '0000-0000-0000' },
                        )}
                    </Section>

                    <Section title="Address">
                        {textField('address', 'Street address', {
                            maxLength: 255,
                            fieldClassName: 'sm:col-span-2 2xl:col-span-3',
                            hint: 'Unit, building, street and barangay.',
                            autoComplete: 'street-address',
                        })}
                        {textField('city', 'City or municipality', {
                            maxLength: 100,
                        })}
                        {textField('province', 'Province', {
                            maxLength: 100,
                            list: 'provinces',
                            hint: 'Type to search.',
                        })}
                        <datalist id="provinces">
                            {PROVINCES.map((province) => (
                                <option key={province} value={province} />
                            ))}
                        </datalist>
                        {textField('zip_code', 'ZIP code', {
                            maxLength: 4,
                            inputMode: 'numeric',
                            autoComplete: 'postal-code',
                        })}
                    </Section>

                    <Section title="Contact">
                        {textField('email', 'Email', {
                            type: 'email',
                            maxLength: 255,
                        })}
                        {textField('phone', 'Phone', {
                            type: 'tel',
                            maxLength: 30,
                        })}
                    </Section>

                    <div className="flex justify-end px-5 py-4">
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            {profile ? 'Save changes' : 'Create company'}
                        </Button>
                    </div>
                </form>
            </Page>
        </>
    );
}

function Section({
    title,
    note,
    children,
}: {
    title: string;
    note?: string;
    children: ReactNode;
}) {
    return (
        <fieldset className="grid gap-x-8 gap-y-4 border-b px-5 py-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
            <legend className="sr-only">{title}</legend>
            <div aria-hidden="true">
                <p className="font-medium">{title}</p>
                {note && (
                    <p className="mt-1 text-sm text-muted-foreground">{note}</p>
                )}
            </div>
            <div className="grid gap-5 sm:grid-cols-2 2xl:grid-cols-3">
                {children}
            </div>
        </fieldset>
    );
}

CompanyProfile.layout = {
    breadcrumbs: [{ title: 'Company Profile', href: edit() }],
};
