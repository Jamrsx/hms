import type { ComponentProps } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = Omit<ComponentProps<'input'>, 'id' | 'name' | 'ref'> & {
    /** Also the field's name. */
    id: string;
    label: string;
    error?: string;
};

/** A labelled field for the sign-in pages, with its error linked to the input. */
export function AuthField({
    id,
    label,
    error,
    type = 'text',
    ...props
}: Props) {
    const errorId = `${id}-error`;
    const inputProps = {
        ...props,
        id,
        name: id,
        className: 'md:text-base',
        'aria-invalid': error ? true : undefined,
        'aria-describedby': error ? errorId : undefined,
    };

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {type === 'password' ? (
                <PasswordInput {...inputProps} />
            ) : (
                <Input type={type} {...inputProps} />
            )}
            <AuthError id={errorId} message={error} />
        </div>
    );
}

export function AuthError({ id, message }: { id: string; message?: string }) {
    return (
        <InputError
            id={id}
            message={message}
            role="alert"
            className="font-medium text-destructive"
        />
    );
}
