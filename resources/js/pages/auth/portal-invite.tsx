import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login, logout } from '@/routes';
import { store } from '@/routes/portal/invite';

type Props = {
    /** Null when the link does not work, for whatever reason. */
    invitation: {
        token: string;
        company: string;
        name: string;
        email: string | null;
    } | null;
    signedInAs: string | null;
    passwordRules: string;
};

export default function PortalInvite({
    invitation,
    signedInAs,
    passwordRules,
}: Props) {
    if (!invitation) {
        return (
            <>
                <Head title="Link not working - Kinsena" />
                <div className="mt-6 grid justify-items-start gap-6">
                    <p>
                        This link no longer works. It may have been used,
                        replaced or cancelled, or it is older than 7 days. Ask
                        your HR contact for a new one.
                    </p>
                    <Button asChild variant="outline">
                        <Link href={login()}>Log in</Link>
                    </Button>
                </div>
            </>
        );
    }

    if (signedInAs) {
        return (
            <>
                <Head title="Employee account - Kinsena" />
                <div className="mt-6 grid justify-items-start gap-6">
                    <p className="wrap-anywhere">
                        This link is for {invitation.name} at{' '}
                        {invitation.company}, but you are signed in as{' '}
                        {signedInAs}. Log out, then open the link again.
                    </p>
                    <Button asChild variant="outline">
                        <Link href={logout()} as="button">
                            Log out
                        </Link>
                    </Button>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Employee account - Kinsena" />
            <Form
                {...store.form(invitation.token)}
                resetOnError={['password', 'password_confirmation']}
                className="mt-6 grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <p className="wrap-anywhere">
                            Hello, {invitation.name}. Choose how you sign in to{' '}
                            {invitation.company}.
                        </p>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Sign-in email</Label>
                            <Input
                                id="email"
                                name="email"
                                type="email"
                                required
                                autoComplete="username"
                                defaultValue={invitation.email ?? ''}
                                aria-invalid={!!errors.email}
                                aria-describedby="email-error"
                            />
                            <InputError
                                id="email-error"
                                message={errors.email}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                aria-invalid={!!errors.password}
                                aria-describedby="password-error"
                            />
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Repeat password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                            />
                        </div>
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Create account
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

PortalInvite.layout = { title: 'Employee account' };
