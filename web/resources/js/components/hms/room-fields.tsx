import type { Ref } from 'react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type RoomOption = { id: number; name: string };

export type RoomOptions = { floors: RoomOption[]; categories: RoomOption[] };

export type RoomValues = { floor: string; number: string; category: string };

type Props = {
    values: RoomValues;
    onChange: (change: Partial<RoomValues>) => void;
    errors: Record<string, string | undefined>;
    options: RoomOptions;
    readOnly: boolean;
    numberRef?: Ref<HTMLInputElement>;
};

/**
 * Floor, number and category of a room. Floors and categories are picked from
 * the suggestions or typed; a new name is created with the room.
 */
export function RoomFields({
    values,
    onChange,
    errors,
    options,
    readOnly,
    numberRef,
}: Props) {
    return (
        <>
            <Field
                label="Floor"
                value={values.floor}
                onChange={(floor) => onChange({ floor })}
                error={errors.floor}
                suggestions={options.floors}
                placeholder="2nd floor"
                maxLength={100}
                readOnly={readOnly}
                required
            />
            <Field
                label="Room number"
                value={values.number}
                onChange={(number) => onChange({ number })}
                error={errors.number}
                placeholder="201"
                maxLength={20}
                readOnly={readOnly}
                inputRef={numberRef}
                required
            />
            <Field
                label="Category (optional)"
                value={values.category}
                onChange={(category) => onChange({ category })}
                error={errors.category}
                suggestions={options.categories}
                placeholder="Deluxe"
                maxLength={100}
                readOnly={readOnly}
            />
        </>
    );
}

function Field({
    label,
    value,
    onChange,
    error,
    suggestions,
    inputRef,
    ...input
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    suggestions?: RoomOption[];
    inputRef?: Ref<HTMLInputElement>;
    placeholder: string;
    maxLength: number;
    readOnly: boolean;
    required?: boolean;
}) {
    const id = useId();
    const listId = `${id}-list`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                {...input}
                ref={inputRef}
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                list={suggestions ? listId : undefined}
                autoComplete="off"
                aria-invalid={error ? true : undefined}
            />
            {suggestions && (
                <datalist id={listId}>
                    {suggestions.map((option) => (
                        <option key={option.id} value={option.name} />
                    ))}
                </datalist>
            )}
            <InputError message={error} />
        </div>
    );
}
