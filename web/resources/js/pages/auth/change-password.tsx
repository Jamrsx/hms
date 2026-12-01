import { Form, Head } from '@inertiajs/react';
import { AuthField } from '@/components/auth-field';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password/change';

type Props = {
    passwordRules: string;
};

export default function ChangePassword({ passwordRules }: Props) {
    return (
        <>
            <Head title="Set your password" />

            <Form
                {...update.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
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
                            data-test="change-password-button"
                        >
                            {processing && <Spinner />}
                            Save password
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ChangePassword.layout = {
    title: 'Set your password',
    description:
        'You are using a temporary password. Choose your own to continue.',
};
