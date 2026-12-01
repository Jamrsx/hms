import { Form, Head } from '@inertiajs/react';
import { AuthField } from '@/components/auth-field';
import { AuthStatus } from '@/components/auth-status';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Forgot password" />

            <AuthStatus message={status} />

            <Form {...email.form()} className="grid gap-5">
                {({ processing, errors }) => (
                    <>
                        <AuthField
                            id="email"
                            label="Email address"
                            type="email"
                            error={errors.email}
                            autoComplete="off"
                            autoFocus
                        />

                        <Button
                            className="h-11 w-full"
                            disabled={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing && <Spinner />}
                            Email password reset link
                        </Button>
                    </>
                )}
            </Form>

            <TextLink
                href={login()}
                className="mt-2 inline-flex min-h-11 items-center text-sm"
            >
                Back to log in
            </TextLink>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Forgot password',
    description: 'Enter your email to receive a password reset link.',
};
