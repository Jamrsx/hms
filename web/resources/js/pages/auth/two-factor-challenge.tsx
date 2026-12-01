import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useMemo, useState } from 'react';
import { AuthError, AuthField } from '@/components/auth-field';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const [showRecoveryInput, setShowRecoveryInput] = useState<boolean>(false);
    const [code, setCode] = useState<string>('');

    const authConfigContent = useMemo<{
        title: string;
        description: string;
        toggleText: string;
    }>(() => {
        if (showRecoveryInput) {
            return {
                title: 'Recovery code',
                description: 'Enter one of your recovery codes.',
                toggleText: 'Use an authentication code instead',
            };
        }

        return {
            title: 'Authentication code',
            description: 'Enter the 6-digit code from your authenticator app.',
            toggleText: 'Use a recovery code instead',
        };
    }, [showRecoveryInput]);

    setLayoutProps({
        title: authConfigContent.title,
        description: authConfigContent.description,
    });

    const toggleRecoveryMode = (clearErrors: () => void): void => {
        setShowRecoveryInput(!showRecoveryInput);
        clearErrors();
        setCode('');
    };

    return (
        <>
            <Head title="Two-factor authentication" />

            <Form
                {...store.form()}
                className="grid gap-5"
                resetOnError
                resetOnSuccess={!showRecoveryInput}
            >
                {({ errors, processing, clearErrors }) => (
                    <>
                        {showRecoveryInput ? (
                            <AuthField
                                id="recovery_code"
                                label="Recovery code"
                                error={errors.recovery_code}
                                autoFocus
                                required
                            />
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="code">
                                    Authentication code
                                </Label>
                                <InputOTP
                                    id="code"
                                    name="code"
                                    containerClassName="w-fit rounded-md has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-hms-brass-ink has-[:focus-visible]:outline-solid"
                                    maxLength={OTP_MAX_LENGTH}
                                    value={code}
                                    onChange={(value) => setCode(value)}
                                    disabled={processing}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    autoFocus
                                    aria-invalid={
                                        errors.code ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.code ? 'code-error' : undefined
                                    }
                                >
                                    <InputOTPGroup>
                                        {Array.from(
                                            { length: OTP_MAX_LENGTH },
                                            (_, index) => (
                                                <InputOTPSlot
                                                    key={index}
                                                    index={index}
                                                    className="size-11 text-base"
                                                />
                                            ),
                                        )}
                                    </InputOTPGroup>
                                </InputOTP>
                                <AuthError
                                    id="code-error"
                                    message={errors.code}
                                />
                            </div>
                        )}

                        <Button
                            type="submit"
                            className="h-11 w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Continue
                        </Button>

                        <button
                            type="button"
                            className="-mt-3 inline-flex min-h-11 cursor-pointer items-center justify-self-start text-sm text-foreground underline decoration-hms-brass underline-offset-4 hover:decoration-current"
                            onClick={() => toggleRecoveryMode(clearErrors)}
                        >
                            {authConfigContent.toggleText}
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}
