import { Form, Head, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { AuthField } from '@/components/auth-field';
import { AuthStatus } from '@/components/auth-status';
import PasskeyVerify from '@/components/passkey-verify';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    // A blocked account that was already signed in lands here with its message on the page itself.
    const { errors: pageErrors } = usePage().props;

    return (
        <>
            <Head title="Log in" />

            <AuthStatus message={status} />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <AuthField
                            id="email"
                            label="Email address"
                            type="email"
                            error={errors.email ?? pageErrors.email}
                            required
                            autoFocus
                            autoComplete="email"
                        />
                        <AuthField
                            id="password"
                            label="Password"
                            type="password"
                            error={errors.password}
                            required
                            autoComplete="current-password"
                        />

                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="remember"
                                name="remember"
                                className="relative size-5 after:absolute after:-inset-3"
                            />
                            <Label
                                htmlFor="remember"
                                className="flex min-h-11 items-center"
                            >
                                Remember me
                            </Label>
                        </div>

                        <Button
                            type="submit"
                            className="h-11 w-full"
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Log in
                        </Button>
                    </>
                )}
            </Form>

            {canResetPassword && (
                <TextLink
                    href={request()}
                    className="mt-2 inline-flex min-h-11 items-center text-sm"
                >
                    Forgot your password?
                </TextLink>
            )}

            <PasskeyVerify />

            <Button asChild variant="outline" className="mt-4 w-full">
                <a href="/download-app">
                    <Download />
                    Download App
                </a>
            </Button>

            <p className="mt-6 text-sm text-pretty text-muted-foreground">
                No account? Your supervisor or Front Office creates it for you.
            </p>
        </>
    );
}

Login.layout = {
    title: 'Log in',
    description: 'Use your staff email and password.',
};
