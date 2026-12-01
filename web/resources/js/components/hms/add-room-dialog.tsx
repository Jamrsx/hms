import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import type { RoomOptions, RoomValues } from '@/components/hms/room-fields';
import { RoomFields } from '@/components/hms/room-fields';
import { postAction, ROOM_EDIT_PROPS } from '@/components/hms/room-panel';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { store } from '@/routes/rooms';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: RoomOptions;
};

/**
 * Adds rooms from the board. It stays open after each room and keeps the floor
 * and category, so a whole floor is typed as number, Enter, number, Enter.
 */
export function AddRoomDialog({ open, onOpenChange, options }: Props) {
    const [values, setValues] = useState<RoomValues>({
        floor: '',
        number: '',
        category: '',
    });
    const [added, setAdded] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>(
        {},
    );
    const [processing, setProcessing] = useState(false);
    const numberInput = useRef<HTMLInputElement>(null);

    const change = (next: boolean) => {
        if (!next) {
            setValues((current) => ({ ...current, number: '' }));
            setAdded(false);
            setErrors({});
        }

        onOpenChange(next);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        setErrors({});
        postAction(
            store.url(),
            values,
            {
                reload: ROOM_EDIT_PROPS,
                onSuccess: () => {
                    setAdded(true);
                    setValues((current) => ({ ...current, number: '' }));
                    numberInput.current?.focus();
                },
                onError: setErrors,
            },
            setProcessing,
        );
    };

    return (
        <Dialog open={open} onOpenChange={change}>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>Add room</DialogTitle>
                        <DialogDescription>
                            {added
                                ? 'Type the next room number, or press Done.'
                                : 'Pick a floor and category, or type new ones.'}
                        </DialogDescription>
                    </DialogHeader>

                    <RoomFields
                        values={values}
                        onChange={(update) =>
                            setValues((current) => ({ ...current, ...update }))
                        }
                        errors={errors}
                        options={options}
                        readOnly={processing}
                        numberRef={numberInput}
                    />

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11 px-4"
                            onClick={() => change(false)}
                        >
                            {added ? 'Done' : 'Cancel'}
                        </Button>
                        <Button
                            type="submit"
                            className="h-11 px-4"
                            disabled={processing}
                        >
                            Add room
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
