import { Form, Head } from '@inertiajs/react';
import { AuthField } from '@/components/auth-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    return (
        <>
            <Head title="Reset password" />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <AuthField
                            id="email"
                            label="Email address"
                            type="email"
                            error={errors.email}
                            autoComplete="email"
                            value={email}
                            readOnly
                        />
                        <AuthField
                            id="password"
                            label="New password"
                            type="password"
                            error={errors.password}
                            autoComplete="new-password"
                            autoFocus
                            passwordrules={passwordRules}
                        />
                        <AuthField
                            id="password_confirmation"
                            label="Confirm new password"
                            type="password"
                            error={errors.password_confirmation}
                            autoComplete="new-password"
                            passwordrules={passwordRules}
                        />

                        <Button
                            type="submit"
                            className="h-11 w-full"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            Reset password
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Reset password',
    description: 'Choose a new password for your account.',
};
