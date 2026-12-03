import { Link, router, usePage } from '@inertiajs/react';
import { ImageOff, TriangleAlert } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import type { RoomOptions, RoomValues } from '@/components/hms/room-fields';
import { RoomFields } from '@/components/hms/room-fields';
import { StatusFob } from '@/components/hms/status-fob';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import {
    BOARD_PROPS,
    etaFromClock,
    formatAgo,
    formatClock,
    formatEta,
    formatStamp,
    ROOM_STATUS_META,
} from '@/lib/hms';
import { fieldClass, fileFieldClass } from '@/lib/styles';
import { cn } from '@/lib/utils';
import { index as inspectionsIndex } from '@/routes/inspections';
import { store as storeProblem } from '@/routes/problems';
import {
    assign,
    checkedOut,
    occupied,
    unassign,
    update as updateRoom,
    urgent,
} from '@/routes/rooms';
import {
    clear as clearOutOfOrder,
    set as setOutOfOrder,
} from '@/routes/rooms/out-of-order';
import {
    approve,
    eta as updateEta,
    finish,
    refuse,
    sendBack,
    start,
} from '@/routes/tasks';
import type {
    HousekeeperOption,
    RoomCard,
    RoomDetail,
    RoomStatus,
} from '@/types/hms';

type Errors = Record<string, string | undefined>;

/** The board plus its filters, which list floors and categories made with a room. */
export const ROOM_EDIT_PROPS = [...BOARD_PROPS, 'options'] as const;

type PostOptions = {
    method?: 'post' | 'put';
    onSuccess?: () => void;
    onError?: (errors: Errors) => void;
    forceFormData?: boolean;
    /** The page props to reload afterwards; the rooms board's props by default. */
    reload?: readonly string[];
};

/**
 * Posts a room action and reloads only the props the calling screen polls
 * (the rooms board's by default), so the open panel and the screen refresh
 * together.
 */
export function postAction(
    url: string,
    data: Record<string, unknown>,
    {
        method = 'post',
        onSuccess,
        onError,
        forceFormData,
        reload,
    }: PostOptions = {},
    setProcessing?: (value: boolean) => void,
) {
    router[method](url, data as never, {
        only: [...(reload ?? BOARD_PROPS)],
        preserveScroll: true,
        preserveState: true,
        forceFormData,
        onStart: () => setProcessing?.(true),
        onFinish: () => setProcessing?.(false),
        onSuccess: (page) => {
            const errors = page.props.errors as Errors | undefined;

            if (!errors || Object.keys(errors).length === 0) {
                onSuccess?.();
            }
        },
        onError: (errors) => onError?.(errors as Errors),
    });
}

const taskTypeFor = (statuses: RoomStatus[]) =>
    statuses.every((status) => status === 'occupied')
        ? 'stay_over'
        : statuses.some((status) => status === 'occupied')
          ? null
          : 'checkout';

const actionClass =
    'h-auto min-h-11 justify-center px-4 py-2 text-center whitespace-normal';

/* ------------------------------------------------------------------------ */
/* Assign (single room from the panel, or many from supervisor multi-select) */
/* ------------------------------------------------------------------------ */

type AssignDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    rooms: Pick<RoomCard, 'id' | 'number' | 'status'>[];
    housekeepers: HousekeeperOption[];
    currentHousekeeper?: string | null;
    onAssigned?: () => void;
    /** Props of the calling screen to reload after assigning. */
    reload?: readonly string[];
};

export function AssignDialog({
    open,
    onOpenChange,
    rooms,
    housekeepers,
    currentHousekeeper,
    onAssigned,
    reload,
}: AssignDialogProps) {
    const [housekeeperId, setHousekeeperId] = useState<number | null>(null);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const type = taskTypeFor(rooms.map((room) => room.status));
    const numbers = rooms.map((room) => room.number).join(', ');

    const close = (next: boolean) => {
        if (!next) {
            setHousekeeperId(null);
            setErrors({});
        }

        onOpenChange(next);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (housekeeperId === null || type === null) {
            return;
        }

        postAction(
            assign.url(),
            {
                room_ids: rooms.map((room) => room.id),
                housekeeper_id: housekeeperId,
                type,
                expected_status: Object.fromEntries(
                    rooms.map((room) => [room.id, room.status]),
                ),
            },
            {
                reload,
                onSuccess: () => {
                    close(false);
                    onAssigned?.();
                },
                onError: setErrors,
            },
            setProcessing,
        );
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="sm:max-w-md">
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            {rooms.length === 1
                                ? `Assign room ${numbers}`
                                : `Assign ${rooms.length} rooms`}
                        </DialogTitle>
                        <DialogDescription>
                            {type === 'stay_over'
                                ? 'Stay-over clean: the guest keeps the room.'
                                : type === 'checkout'
                                  ? 'Checkout clean, then inspection.'
                                  : 'Occupied rooms get a stay-over clean and the rest a checkout clean. Assign them separately.'}
                            {rooms.length > 1 && ` Rooms ${numbers}.`}
                        </DialogDescription>
                    </DialogHeader>

                    {housekeepers.length === 0 ? (
                        <p className="rounded-md bg-hms-brass-wash px-3 py-3 text-sm">
                            No housekeeper you can assign is timed in.
                        </p>
                    ) : (
                        <fieldset className="grid gap-1">
                            <legend className="mb-2 text-sm font-medium">
                                Housekeeper on shift
                            </legend>
                            {housekeepers.map((housekeeper) => (
                                <label
                                    key={housekeeper.id}
                                    className={cn(
                                        'flex min-h-11 cursor-pointer items-center gap-3 rounded-md border px-3 text-sm',
                                        housekeeperId === housekeeper.id
                                            ? 'border-hms-walnut bg-hms-brass-wash'
                                            : 'border-border bg-card hover:bg-accent',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="housekeeper_id"
                                        value={housekeeper.id}
                                        checked={
                                            housekeeperId === housekeeper.id
                                        }
                                        onChange={() =>
                                            setHousekeeperId(housekeeper.id)
                                        }
                                        className="hms-choice"
                                    />
                                    <span className="font-medium">
                                        {housekeeper.name}
                                    </span>
                                    {currentHousekeeper ===
                                        housekeeper.name && (
                                        <span className="ml-auto text-xs text-muted-foreground">
                                            Assigned now
                                        </span>
                                    )}
                                </label>
                            ))}
                        </fieldset>
                    )}

                    <InputError
                        message={
                            errors.housekeeper_id ??
                            errors.room ??
                            errors.room_ids ??
                            errors.expected_status ??
                            errors.type
                        }
                    />

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => close(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            className={actionClass}
                            disabled={
                                processing ||
                                housekeeperId === null ||
                                type === null
                            }
                        >
                            Assign
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/* ------------------------------------------------------------------------ */
/* Small dialogs                                                            */
/* ------------------------------------------------------------------------ */

type NoteDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    label: string;
    submitLabel: string;
    required?: boolean;
    destructive?: boolean;
    onSubmit: (
        note: string,
        handlers: PostOptions,
        setProcessing: (value: boolean) => void,
    ) => void;
};

function NoteDialog({
    open,
    onOpenChange,
    title,
    description,
    label,
    submitLabel,
    required = false,
    destructive = false,
    onSubmit,
}: NoteDialogProps) {
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const close = (next: boolean) => {
        if (!next) {
            setNote('');
            setErrors({});
        }

        onOpenChange(next);
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="sm:max-w-md">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        onSubmit(
                            note.trim(),
                            {
                                onSuccess: () => close(false),
                                onError: setErrors,
                            },
                            setProcessing,
                        );
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="panel-note">{label}</Label>
                        <textarea
                            id="panel-note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                            required={required}
                            maxLength={500}
                            rows={3}
                            className={fieldClass}
                        />
                        <InputError message={errors.note ?? errors.room} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => close(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            className={actionClass}
                            disabled={
                                processing || (required && note.trim() === '')
                            }
                        >
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const NEEDED_IN = [15, 30, 45, 60, 90, 120];

/** Marks a room urgent with an optional reason and a time it is needed by; the housekeeper sees both. */
function UrgentDialog({
    open,
    onOpenChange,
    roomNumber,
    onSubmit,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    roomNumber: string;
    onSubmit: (
        data: { note: string | null; needed_in: number | null },
        handlers: PostOptions,
        setProcessing: (value: boolean) => void,
    ) => void;
}) {
    const [note, setNote] = useState('');
    const [neededIn, setNeededIn] = useState<number | null>(null);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const close = (next: boolean) => {
        if (!next) {
            setNote('');
            setNeededIn(null);
            setErrors({});
        }

        onOpenChange(next);
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="sm:max-w-md">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        onSubmit(
                            { note: note.trim() || null, needed_in: neededIn },
                            {
                                onSuccess: () => close(false),
                                onError: setErrors,
                            },
                            setProcessing,
                        );
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>
                            Room {roomNumber}: guest waiting
                        </DialogTitle>
                        <DialogDescription>
                            The housekeeper's tablet rings and the room moves to
                            the top of their list.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="urgent-note">Reason (optional)</Label>
                        <input
                            id="urgent-note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                            maxLength={200}
                            placeholder="Guest waiting at the lobby"
                            className={fieldClass}
                        />
                        <InputError message={errors.note ?? errors.room} />
                    </div>
                    <div className="grid gap-2">
                        <span className="text-sm font-medium">
                            Needed in (optional)
                        </span>
                        <div className="flex flex-wrap gap-2">
                            {NEEDED_IN.map((minutes) => (
                                <button
                                    key={minutes}
                                    type="button"
                                    aria-pressed={neededIn === minutes}
                                    onClick={() =>
                                        setNeededIn(
                                            neededIn === minutes
                                                ? null
                                                : minutes,
                                        )
                                    }
                                    className={cn(
                                        'h-9 rounded-md border px-3 text-sm',
                                        neededIn === minutes
                                            ? 'border-hms-urgent bg-hms-urgent text-white'
                                            : 'bg-card hover:bg-accent',
                                    )}
                                >
                                    {minutes < 60
                                        ? `${minutes} min`
                                        : `${minutes / 60} h`}
                                </button>
                            ))}
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => close(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            className={cn(
                                actionClass,
                                'bg-hms-urgent text-white hover:bg-hms-urgent/90',
                            )}
                            disabled={processing}
                        >
                            Mark urgent
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

type SendBackDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The room as the user saw it when opening the dialog. */
    room: Pick<RoomCard, 'number' | 'status'>;
    taskId: number;
    housekeeper: string;
    reload?: readonly string[];
};

/** Sends a room under inspection back to its housekeeper with a required note. */
export function SendBackDialog({
    open,
    onOpenChange,
    room,
    taskId,
    housekeeper,
    reload,
}: SendBackDialogProps) {
    return (
        <NoteDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Send room ${room.number} back to ${housekeeper}`}
            description="The room goes back to the same housekeeper. Say what to fix."
            label="What needs fixing"
            submitLabel="Send back"
            required
            onSubmit={(note, handlers, setBusy) =>
                postAction(
                    sendBack.url(taskId),
                    { expected_status: room.status, note },
                    { ...handlers, reload },
                    setBusy,
                )
            }
        />
    );
}

const ETA_MINUTES = [15, 20, 30, 45, 60, 90];

type EtaDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    submitLabel: string;
    housekeeper: string;
    onSubmit: (
        eta: Date,
        handlers: PostOptions,
        setProcessing: (value: boolean) => void,
    ) => void;
};

function EtaDialog({
    open,
    onOpenChange,
    title,
    submitLabel,
    housekeeper,
    onSubmit,
}: EtaDialogProps) {
    const [minutes, setMinutes] = useState<number | null>(null);
    const [clock, setClock] = useState('');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const now = new Date();
    const eta =
        minutes !== null
            ? new Date(now.getTime() + minutes * 60000)
            : clock
              ? etaFromClock(clock, now)
              : null;

    const close = (next: boolean) => {
        if (!next) {
            setMinutes(null);
            setClock('');
            setErrors({});
        }

        onOpenChange(next);
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="sm:max-w-md">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (eta) {
                            onSubmit(
                                eta,
                                {
                                    onSuccess: () => close(false),
                                    onError: setErrors,
                                },
                                setProcessing,
                            );
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>
                            When will {housekeeper} finish? Front Office passes
                            this ETA to the guest.
                        </DialogDescription>
                    </DialogHeader>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">
                            Done in
                        </legend>
                        <div className="grid grid-cols-3 gap-2">
                            {ETA_MINUTES.map((value) => (
                                <button
                                    key={value}
                                    type="button"
                                    aria-pressed={minutes === value}
                                    onClick={() => {
                                        setMinutes(value);
                                        setClock('');
                                    }}
                                    className={cn(
                                        'h-11 rounded-md border text-sm font-semibold tabular-nums',
                                        minutes === value
                                            ? 'border-hms-walnut bg-hms-walnut text-primary-foreground'
                                            : 'border-input bg-card hover:bg-accent',
                                    )}
                                >
                                    {value} min
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    <div className="grid gap-2">
                        <Label htmlFor="eta-clock">Or done at</Label>
                        <input
                            id="eta-clock"
                            type="time"
                            value={clock}
                            onChange={(event) => {
                                setClock(event.target.value);
                                setMinutes(null);
                            }}
                            className={fieldClass}
                        />
                    </div>
                    <p
                        className="text-sm text-muted-foreground"
                        aria-live="polite"
                    >
                        {eta
                            ? `ETA ${formatEta(eta.toISOString(), now)}`
                            : 'Pick minutes or a time, 5 minutes to 8 hours from now.'}
                    </p>
                    <InputError message={errors.eta ?? errors.room} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => close(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            className={actionClass}
                            disabled={processing || eta === null}
                        >
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

type ProblemDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    room: RoomDetail;
    housekeeper: { id: number; name: string };
};

function ProblemDialog({
    open,
    onOpenChange,
    room,
    housekeeper,
}: ProblemDialogProps) {
    const [description, setDescription] = useState('');
    const [kind, setKind] = useState('damaged');
    const [photos, setPhotos] = useState<File[]>([]);
    const [setOoo, setSetOoo] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [inputKey, setInputKey] = useState(0);

    const close = (next: boolean) => {
        if (!next) {
            setDescription('');
            setKind('damaged');
            setPhotos([]);
            setSetOoo(false);
            setErrors({});
            setInputKey((key) => key + 1);
        }

        onOpenChange(next);
    };

    const photoError =
        errors.photos ??
        Object.entries(errors).find(([key]) => key.startsWith('photos.'))?.[1];

    return (
        <Dialog open={open} onOpenChange={close}>
            <DialogContent className="sm:max-w-md">
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        postAction(
                            storeProblem.url(),
                            {
                                room_id: room.id,
                                kind,
                                description: description.trim(),
                                photos,
                                on_behalf_of_id: housekeeper.id,
                                set_out_of_order: setOoo ? 1 : 0,
                            },
                            {
                                forceFormData: true,
                                onSuccess: () => close(false),
                                onError: setErrors,
                            },
                            setProcessing,
                        );
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>
                            Report a problem in room {room.number} for{' '}
                            {housekeeper.name}
                        </DialogTitle>
                        <DialogDescription>
                            Recorded as reported by you for {housekeeper.name}.
                            Front Office and housekeeping are notified.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="problem-kind">Type of problem</Label>
                        <select
                            id="problem-kind"
                            value={kind}
                            onChange={(event) => setKind(event.target.value)}
                            className={fieldClass}
                        >
                            <option value="damaged">Damaged</option>
                            <option value="missing">Missing item</option>
                            <option value="repair">Needs repair</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="problem-description">
                            What is the problem?
                        </Label>
                        <textarea
                            id="problem-description"
                            value={description}
                            onChange={(event) =>
                                setDescription(event.target.value)
                            }
                            required
                            maxLength={1000}
                            rows={3}
                            className={fieldClass}
                        />
                        <InputError message={errors.description} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="problem-photos">
                            Photos (1 to 5, up to 8 MB each)
                        </Label>
                        <input
                            key={inputKey}
                            id="problem-photos"
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/heic"
                            multiple
                            required
                            onChange={(event) =>
                                setPhotos(Array.from(event.target.files ?? []))
                            }
                            className={fileFieldClass}
                        />
                        <InputError message={photoError} />
                    </div>
                    {room.can.outOfOrder && (
                        <label className="flex min-h-11 items-center gap-3 text-sm">
                            <input
                                type="checkbox"
                                checked={setOoo}
                                onChange={(event) =>
                                    setSetOoo(event.target.checked)
                                }
                                className="hms-choice"
                            />
                            Also set room {room.number} Out of order
                        </label>
                    )}
                    <InputError
                        message={errors.on_behalf_of_id ?? errors.room}
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className={actionClass}
                            onClick={() => close(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            className={actionClass}
                            disabled={
                                processing ||
                                description.trim() === '' ||
                                photos.length === 0
                            }
                        >
                            Send problem report
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/* ------------------------------------------------------------------------ */
/* Edit details (Front Office)                                              */
/* ------------------------------------------------------------------------ */

function EditRoomDialog({
    open,
    onOpenChange,
    room,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    room: RoomDetail;
    options: RoomOptions;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                {/* Mounted on each opening, so it always starts from the room. */}
                <EditRoomForm
                    room={room}
                    options={options}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function EditRoomForm({
    room,
    options,
    onClose,
}: {
    room: RoomDetail;
    options: RoomOptions;
    onClose: () => void;
}) {
    const [values, setValues] = useState<RoomValues>({
        floor: room.floor,
        number: room.number,
        category: room.category ?? '',
    });
    const [notes, setNotes] = useState(room.notes ?? '');
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        setErrors({});
        postAction(
            updateRoom.url(room.id),
            { ...values, notes },
            {
                method: 'put',
                reload: ROOM_EDIT_PROPS,
                onSuccess: onClose,
                onError: setErrors,
            },
            setProcessing,
        );
    };

    return (
        <form onSubmit={submit} className="grid gap-4">
            <DialogHeader>
                <DialogTitle>Edit room {room.number}</DialogTitle>
                <DialogDescription>
                    Pick a floor and category, or type new ones.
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
            />
            <div className="grid gap-2">
                <Label htmlFor="edit-room-notes">Notes (optional)</Label>
                <textarea
                    id="edit-room-notes"
                    value={notes}
                    onChange={(event) => setNotes(event.target.value)}
                    maxLength={1000}
                    rows={2}
                    readOnly={processing}
                    aria-invalid={errors.notes ? true : undefined}
                    className={fieldClass}
                />
                <InputError message={errors.notes} />
            </div>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    className={actionClass}
                    onClick={onClose}
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    className={actionClass}
                    disabled={processing}
                >
                    Save changes
                </Button>
            </DialogFooter>
        </form>
    );
}

/* ------------------------------------------------------------------------ */
/* The panel                                                                */
/* ------------------------------------------------------------------------ */

type DialogName =
    | 'edit'
    | 'assign'
    | 'outOfOrder'
    | 'sendBack'
    | 'start'
    | 'eta'
    | 'problem'
    | 'urgent'
    | null;

type Props = {
    roomId: number | null;
    room: RoomDetail | null | undefined;
    housekeepers: HousekeeperOption[];
    options: RoomOptions;
    now: Date;
    onClose: () => void;
    /** Whether a dialog is open in the panel; the board stops polling meanwhile. */
    onDialogChange: (open: boolean) => void;
};

function Section({
    title,
    children,
    className,
}: {
    title: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('border-t px-5 py-5', className)}>
            <h3 className="mb-3 text-sm font-semibold">{title}</h3>
            {children}
        </section>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid grid-cols-[7.5rem_1fr] gap-3 py-1 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="min-w-0 font-medium">{children}</dd>
        </div>
    );
}

export function RoomPanel({
    roomId,
    room,
    housekeepers,
    options,
    now,
    onClose,
    onDialogChange,
}: Props) {
    const { errors } = usePage().props as { errors: Errors };
    const [dialog, setDialog] = useState<DialogName>(null);
    const [processing, setProcessing] = useState(false);
    const loaded = room !== undefined && (room === null || room.id === roomId);
    const detail = loaded ? room : null;
    const task = detail?.openTask ?? null;
    const forName = task?.housekeeper.name ?? '';
    // Dialogs act on the room as it was when the dialog opened, never on a later poll.
    const [seen, setSeen] = useState<RoomDetail | null>(null);
    const seenTask = seen?.openTask ?? null;
    const seenName = seenTask?.housekeeper.name ?? '';

    useEffect(() => {
        onDialogChange(dialog !== null);
    }, [dialog, onDialogChange]);

    const openDialog = (name: DialogName) => {
        setSeen(detail);
        setDialog(name);
    };
    const closeDialog = (open: boolean) => {
        if (!open) {
            setDialog(null);
        }
    };

    const act = (url: string, data: Record<string, unknown> = {}) => {
        if (!detail) {
            return;
        }

        postAction(
            url,
            { expected_status: detail.status, ...data },
            {},
            setProcessing,
        );
    };

    return (
        <Sheet
            open={roomId !== null}
            onOpenChange={(open) => {
                if (!open) {
                    setDialog(null);
                    onClose();
                }
            }}
        >
            <SheetContent
                side="right"
                className="w-full gap-0 overflow-y-auto p-0 sm:max-w-[30rem]"
                data-test="room-panel"
            >
                {!loaded || !detail ? (
                    <>
                        <SheetHeader className="px-5 pt-5 pr-16">
                            <SheetTitle>
                                {loaded ? 'Room not found' : 'Loading room'}
                            </SheetTitle>
                            <SheetDescription>
                                {loaded
                                    ? 'This room no longer exists.'
                                    : 'Fetching the latest state.'}
                            </SheetDescription>
                        </SheetHeader>
                        {!loaded && (
                            <div className="grid gap-3 px-5 py-4">
                                <Skeleton className="h-10 w-28" />
                                <Skeleton className="h-5 w-48" />
                                <Skeleton className="h-24 w-full" />
                            </div>
                        )}
                    </>
                ) : (
                    <>
                        <SheetHeader className="gap-3 px-5 pt-5 pr-16 pb-5">
                            <div className="flex items-center gap-3">
                                <span className="rounded-[3px] bg-hms-brass px-3 py-1.5 font-display text-3xl leading-none font-extrabold text-hms-plate-ink tabular-nums">
                                    {detail.number}
                                </span>
                                <StatusFob
                                    status={detail.status}
                                    urgent={detail.isUrgent}
                                />
                            </div>
                            <SheetTitle className="sr-only">
                                Room {detail.number}
                            </SheetTitle>
                            <SheetDescription>
                                {detail.category ?? 'No category'} ·{' '}
                                {detail.floor}
                            </SheetDescription>
                            {detail.can.edit && (
                                <Button
                                    variant="outline"
                                    className={cn(actionClass, 'self-start')}
                                    onClick={() => openDialog('edit')}
                                >
                                    Edit details
                                </Button>
                            )}
                        </SheetHeader>

                        {errors.room && (
                            <p
                                role="alert"
                                className="mx-5 mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                            >
                                {errors.room}
                            </p>
                        )}

                        <dl className="px-5 pb-5">
                            <Fact label="State">
                                {ROOM_STATUS_META[detail.status].label}
                                {task?.type === 'stay_over' &&
                                    ` · stay-over ${task.status}`}
                            </Fact>
                            {task && (
                                <Fact label="Housekeeper">
                                    {task.housekeeper.name}
                                </Fact>
                            )}
                            {detail.etaAt && (
                                <Fact label="ETA">
                                    {formatEta(detail.etaAt, now)}
                                </Fact>
                            )}
                            {detail.etaAt && (
                                <Fact label="Tell the guest">
                                    Room {detail.number} will be ready at about{' '}
                                    {formatClock(new Date(detail.etaAt))}.
                                </Fact>
                            )}
                            {detail.isUrgent &&
                                (detail.urgentNote || detail.urgentUntil) && (
                                    <Fact label="Urgent">
                                        <span className="text-hms-urgent">
                                            {detail.urgentNote}
                                            {detail.urgentNote &&
                                                detail.urgentUntil &&
                                                ' · '}
                                            {detail.urgentUntil &&
                                                `needed by ${formatClock(new Date(detail.urgentUntil))}`}
                                        </span>
                                    </Fact>
                                )}
                            {task?.startedAt && task.status !== 'assigned' && (
                                <Fact label="Started">
                                    {formatStamp(task.startedAt, now)}
                                </Fact>
                            )}
                            {task?.finishedAt &&
                                task.status === 'inspection' && (
                                    <Fact label="Finished">
                                        {formatStamp(task.finishedAt, now)}
                                    </Fact>
                                )}
                            {task?.sendBackNote && (
                                <Fact label="Sent back">
                                    {task.sendBackNote}
                                </Fact>
                            )}
                            {detail.notes && (
                                <Fact label="Notes">
                                    <span className="break-words whitespace-pre-wrap">
                                        {detail.notes}
                                    </span>
                                </Fact>
                            )}
                            {detail.lastChange && (
                                <Fact label="Last change">
                                    {detail.lastChange.by},{' '}
                                    {formatAgo(detail.lastChange.at, now)}
                                </Fact>
                            )}
                        </dl>

                        <RoleActions
                            detail={detail}
                            processing={processing}
                            act={act}
                            openDialog={openDialog}
                        />

                        {detail.can.onBehalf && task && (
                            <Section title="Supervisor override">
                                {/* Closed by default: the app is the normal way, with photos. */}
                                <details className="group rounded-md border bg-card">
                                    <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-3 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                                        {forName} can't use the app?
                                        <span
                                            aria-hidden="true"
                                            className="text-muted-foreground transition-transform group-open:rotate-90"
                                        >
                                            ›
                                        </span>
                                    </summary>
                                    <div className="border-t px-3 py-3">
                                        <p className="mb-3 text-sm text-muted-foreground">
                                            {forName} normally does these in the
                                            app, with photos. Use them only when
                                            the app can't be used: they are
                                            recorded as done by you for{' '}
                                            {forName}, with no photos.
                                        </p>
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {task.status === 'assigned' && (
                                                <Button
                                                    className={actionClass}
                                                    onClick={() =>
                                                        openDialog('start')
                                                    }
                                                >
                                                    Start for {forName}
                                                </Button>
                                            )}
                                            {task.status === 'cleaning' && (
                                                <>
                                                    <Button
                                                        className={actionClass}
                                                        disabled={processing}
                                                        onClick={() =>
                                                            act(
                                                                finish.url(
                                                                    task.id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        Done for {forName}
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        className={actionClass}
                                                        onClick={() =>
                                                            openDialog('eta')
                                                        }
                                                    >
                                                        Update ETA for {forName}
                                                    </Button>
                                                </>
                                            )}
                                            {task.type === 'stay_over' &&
                                                task.status !==
                                                    'inspection' && (
                                                    <Button
                                                        variant="outline"
                                                        className={actionClass}
                                                        disabled={processing}
                                                        onClick={() =>
                                                            act(
                                                                refuse.url(
                                                                    task.id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        Refused / DND for{' '}
                                                        {forName}
                                                    </Button>
                                                )}
                                            {detail.can.reportProblem && (
                                                <Button
                                                    variant="outline"
                                                    className={actionClass}
                                                    onClick={() =>
                                                        openDialog('problem')
                                                    }
                                                >
                                                    Report problem for {forName}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                </details>
                            </Section>
                        )}

                        {detail.openProblems.length > 0 && (
                            <Section title="Open problem reports">
                                <ul className="grid gap-4">
                                    {detail.openProblems.map((problem) => (
                                        <li key={problem.id}>
                                            <p className="flex gap-2 text-sm">
                                                <TriangleAlert
                                                    className="mt-0.5 size-4 shrink-0 text-hms-dirty"
                                                    aria-hidden="true"
                                                />
                                                <span className="whitespace-pre-wrap">
                                                    {problem.description}
                                                </span>
                                            </p>
                                            <p className="mt-1 pl-6 text-xs text-muted-foreground">
                                                {problem.reportedBy}
                                                {problem.onBehalfOf &&
                                                    ` for ${problem.onBehalfOf}`}
                                                ,{' '}
                                                {formatAgo(
                                                    problem.createdAt,
                                                    now,
                                                )}
                                            </p>
                                            <div className="mt-2 flex flex-wrap gap-2 pl-6">
                                                {problem.photos.length ===
                                                    0 && (
                                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        <ImageOff
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        No photos
                                                    </span>
                                                )}
                                                {problem.photos.map((photo) => (
                                                    <a
                                                        key={photo.id}
                                                        href={photo.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="rounded-md"
                                                    >
                                                        <img
                                                            src={photo.url}
                                                            alt={`Problem in room ${detail.number}: ${photo.name}`}
                                                            className="size-20 rounded-md border object-cover"
                                                        />
                                                    </a>
                                                ))}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}

                        {detail.openRequests.length > 0 && (
                            <Section title="Open requests">
                                <ul className="grid gap-3">
                                    {detail.openRequests.map((request) => (
                                        <li
                                            key={request.id}
                                            className="text-sm"
                                        >
                                            <p>{request.message}</p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {request.from}
                                                {request.onBehalfOf &&
                                                    ` for ${request.onBehalfOf}`}{' '}
                                                to{' '}
                                                {request.toSide ===
                                                'front_office'
                                                    ? 'Front Office'
                                                    : 'housekeeping'}
                                                ,{' '}
                                                {formatAgo(
                                                    request.createdAt,
                                                    now,
                                                )}{' '}
                                                ·{' '}
                                                {request.status === 'open'
                                                    ? 'Waiting for confirmation'
                                                    : 'Confirmed'}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}

                        <Section title="Status record">
                            {detail.records.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No changes recorded yet.
                                </p>
                            ) : (
                                <ol className="grid gap-3">
                                    {detail.records.map((record) => (
                                        <li
                                            key={record.id}
                                            className="grid grid-cols-[4.75rem_1fr] gap-3 text-sm"
                                        >
                                            <time
                                                dateTime={record.at}
                                                className="text-xs leading-5 text-muted-foreground tabular-nums"
                                            >
                                                {formatStamp(record.at, now)}
                                            </time>
                                            <div className="min-w-0">
                                                <p className="font-medium">
                                                    {record.event}
                                                    {record.from &&
                                                        record.to &&
                                                        record.from !==
                                                            record.to &&
                                                        `: ${ROOM_STATUS_META[record.from].label} to ${ROOM_STATUS_META[record.to].label}`}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {record.by}
                                                    {record.onBehalfOf &&
                                                        ` for ${record.onBehalfOf}`}
                                                    {record.subject &&
                                                        !record.onBehalfOf &&
                                                        ` · ${record.subject}`}
                                                    {record.note &&
                                                        ` · ${record.note}`}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>

                        {seen && (
                            <>
                                {seen.can.edit && (
                                    <EditRoomDialog
                                        open={dialog === 'edit'}
                                        onOpenChange={closeDialog}
                                        room={seen}
                                        options={options}
                                    />
                                )}
                                <AssignDialog
                                    open={dialog === 'assign'}
                                    onOpenChange={closeDialog}
                                    rooms={[seen]}
                                    housekeepers={housekeepers}
                                    currentHousekeeper={
                                        seenTask?.housekeeper.name
                                    }
                                />
                                <NoteDialog
                                    open={dialog === 'outOfOrder'}
                                    onOpenChange={closeDialog}
                                    title={`Set room ${seen.number} Out of order`}
                                    description="Any cleaning work on the room is cancelled. Only Front Office can return it to service."
                                    label="Reason (optional)"
                                    submitLabel="Set Out of order"
                                    destructive
                                    onSubmit={(note, handlers, setBusy) =>
                                        postAction(
                                            setOutOfOrder.url(seen.id),
                                            {
                                                expected_status: seen.status,
                                                note: note || null,
                                            },
                                            handlers,
                                            setBusy,
                                        )
                                    }
                                />
                                <UrgentDialog
                                    open={dialog === 'urgent'}
                                    onOpenChange={closeDialog}
                                    roomNumber={seen.number}
                                    onSubmit={(data, handlers, setBusy) =>
                                        postAction(
                                            urgent.url(seen.id),
                                            {
                                                expected_status: seen.status,
                                                urgent: true,
                                                ...data,
                                            },
                                            handlers,
                                            setBusy,
                                        )
                                    }
                                />
                                {seenTask && (
                                    <>
                                        <SendBackDialog
                                            open={dialog === 'sendBack'}
                                            onOpenChange={closeDialog}
                                            room={seen}
                                            taskId={seenTask.id}
                                            housekeeper={seenName}
                                        />
                                        <EtaDialog
                                            open={dialog === 'start'}
                                            onOpenChange={closeDialog}
                                            title={`Start room ${seen.number} for ${seenName}`}
                                            submitLabel={`Start for ${seenName}`}
                                            housekeeper={seenName}
                                            onSubmit={(
                                                eta,
                                                handlers,
                                                setBusy,
                                            ) =>
                                                postAction(
                                                    start.url(seenTask.id),
                                                    {
                                                        expected_status:
                                                            seen.status,
                                                        eta: eta.toISOString(),
                                                    },
                                                    handlers,
                                                    setBusy,
                                                )
                                            }
                                        />
                                        <EtaDialog
                                            open={dialog === 'eta'}
                                            onOpenChange={closeDialog}
                                            title={`New ETA for room ${seen.number}`}
                                            submitLabel={`Update ETA for ${seenName}`}
                                            housekeeper={seenName}
                                            onSubmit={(
                                                eta,
                                                handlers,
                                                setBusy,
                                            ) =>
                                                postAction(
                                                    updateEta.url(seenTask.id),
                                                    {
                                                        expected_status:
                                                            seen.status,
                                                        eta: eta.toISOString(),
                                                    },
                                                    handlers,
                                                    setBusy,
                                                )
                                            }
                                        />
                                        {seen.can.onBehalf && (
                                            <ProblemDialog
                                                open={dialog === 'problem'}
                                                onOpenChange={closeDialog}
                                                room={seen}
                                                housekeeper={
                                                    seenTask.housekeeper
                                                }
                                            />
                                        )}
                                    </>
                                )}
                            </>
                        )}
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}

/**
 * The room-level actions the user's role allows right now, most likely next
 * step first.
 */
function RoleActions({
    detail,
    processing,
    act,
    openDialog,
}: {
    detail: RoomDetail;
    processing: boolean;
    act: (url: string, data?: Record<string, unknown>) => void;
    openDialog: (name: DialogName) => void;
}) {
    const { can, openTask: task } = detail;
    const buttons: ReactNode[] = [];

    if (can.approve && task) {
        buttons.push(
            <Button
                key="approve"
                className={actionClass}
                disabled={processing}
                onClick={() => act(approve.url(task.id))}
            >
                Approve, room is Ready
            </Button>,
        );
    }

    if (can.sendBack) {
        buttons.push(
            <Button
                key="send-back"
                variant="outline"
                className={actionClass}
                onClick={() => openDialog('sendBack')}
            >
                Send back
            </Button>,
        );
    }

    if (task?.status === 'inspection' && (can.approve || can.sendBack)) {
        buttons.push(
            <Link
                key="review"
                href={`${inspectionsIndex.url({ query: { all: 1 } })}#room-${detail.id}`}
                className={buttonVariants({
                    variant: 'outline',
                    className: actionClass,
                })}
            >
                Review photos
            </Link>,
        );
    }

    if (can.occupy) {
        buttons.push(
            <Button
                key="occupy"
                className={actionClass}
                disabled={processing}
                onClick={() => act(occupied.url(detail.id))}
            >
                Mark Occupied
            </Button>,
        );
    }

    if (can.checkOut) {
        buttons.push(
            <Button
                key="check-out"
                className={actionClass}
                disabled={processing}
                onClick={() => act(checkedOut.url(detail.id))}
            >
                Check out
            </Button>,
        );
    }

    if (can.assign) {
        buttons.push(
            <Button
                key="assign"
                variant={buttons.length === 0 ? 'default' : 'outline'}
                className={actionClass}
                onClick={() => openDialog('assign')}
            >
                {task ? 'Reassign' : 'Assign'}
                {detail.status === 'occupied' ? ' stay-over' : ''}
            </Button>,
        );
    }

    if (can.unassign) {
        buttons.push(
            <Button
                key="unassign"
                variant="outline"
                className={actionClass}
                disabled={processing}
                onClick={() => act(unassign.url(detail.id))}
            >
                Unassign
            </Button>,
        );
    }

    if (can.urgent) {
        buttons.push(
            detail.isUrgent ? (
                <Button
                    key="urgent"
                    variant="outline"
                    className={cn(actionClass, 'sm:col-span-2')}
                    disabled={processing}
                    onClick={() =>
                        act(urgent.url(detail.id), { urgent: false })
                    }
                >
                    Clear urgent request
                </Button>
            ) : (
                <Button
                    key="urgent"
                    variant="outline"
                    className={cn(
                        actionClass,
                        'border-hms-urgent text-hms-urgent hover:bg-hms-urgent hover:text-white sm:col-span-2',
                    )}
                    disabled={processing}
                    onClick={() => openDialog('urgent')}
                >
                    Urgent request: guest waiting
                </Button>
            ),
        );
    }

    if (can.clearOutOfOrder) {
        buttons.push(
            <Button
                key="ooo-dirty"
                className={actionClass}
                disabled={processing}
                onClick={() =>
                    act(clearOutOfOrder.url(detail.id), { to: 'dirty' })
                }
            >
                Back in service: Dirty
            </Button>,
            <Button
                key="ooo-ready"
                variant="outline"
                className={actionClass}
                disabled={processing}
                onClick={() =>
                    act(clearOutOfOrder.url(detail.id), { to: 'ready' })
                }
            >
                Back in service: Ready
            </Button>,
        );
    }

    if (can.outOfOrder) {
        buttons.push(
            <Button
                key="ooo"
                variant="ghost"
                className={cn(actionClass, 'text-destructive')}
                onClick={() => openDialog('outOfOrder')}
            >
                Set Out of order
            </Button>,
        );
    }

    if (buttons.length === 0) {
        if (can.onBehalf) {
            return null;
        }

        return (
            <Section title="Actions">
                <p className="text-sm text-muted-foreground">
                    Nothing to do on this room right now.
                </p>
            </Section>
        );
    }

    return (
        <Section title="Actions">
            <div className="grid gap-2 sm:grid-cols-2">{buttons}</div>
        </Section>
    );
}
