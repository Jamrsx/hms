import { Form, Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import StaffRequestController from '@/actions/App/Http/Controllers/StaffRequestController';
import { Page } from '@/components/hms/page';
import { PageLinks, type Paginated } from '@/components/hms/page-links';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/hms';
import { fieldClass, surfaceClass } from '@/lib/styles';
import { cn } from '@/lib/utils';

type RequestItem = {
    id: number;
    from: string;
    on_behalf_of: string | null;
    to_side: 'front_office' | 'housekeeping';
    to_user: string | null;
    room: string | null;
    message: string;
    reply: string | null;
    status: 'open' | 'confirmed' | 'done' | 'declined';
    created_at: string;
    confirmed_by: string | null;
    confirmed_at: string | null;
    done_by: string | null;
    done_at: string | null;
    can_confirm: boolean;
    can_complete: boolean;
};

type Filters = { tab: 'received' | 'sent'; status: string };
type RoomOption = { id: number; number: string };
type PersonOption = { id: number; name: string; side: string };
type HousekeeperOption = { id: number; name: string };

const sideLabels: Record<string, string> = {
    front_office: 'Front Office',
    housekeeping: 'Housekeeping',
};

const statusLabels: Record<string, string> = {
    open: 'Open',
    confirmed: 'Confirmed',
    done: 'Done',
    declined: 'Declined',
};

const formatTime = (value: string | null) =>
    value ? formatDateTime(value) : '';

export default function RequestsIndex({
    requests,
    filters,
    rooms,
    people,
    housekeepers,
}: {
    requests: Paginated<RequestItem>;
    filters: Filters;
    rooms: RoomOption[];
    people: PersonOption[];
    housekeepers: HousekeeperOption[];
}) {
    const { errors } = usePage().props;
    const [formKey, setFormKey] = useState(0);
    const [side, setSide] = useState('');
    // The form opens on demand, so the requests themselves come first.
    const [composeOpen, setComposeOpen] = useState(false);

    const filter = (change: Partial<Filters>) => {
        const next = { ...filters, ...change };

        router.get(
            StaffRequestController.index.url(),
            { tab: next.tab, status: next.status || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const act = (url: string) => router.post(url, {}, { preserveScroll: true });

    return (
        <>
            <Head title="Requests" />
            <Page
                title="Requests"
                description="Ask Front Office or housekeeping for something"
            >
                {errors.request && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.request}
                    </p>
                )}

                <div className="mb-4 flex justify-end">
                    <Button onClick={() => setComposeOpen(true)}>
                        New request
                    </Button>
                </div>

                <Dialog open={composeOpen} onOpenChange={setComposeOpen}>
                    <DialogContent className="sm:max-w-2xl">
                        <DialogTitle>New request</DialogTitle>
                        <DialogDescription>
                            Ask Front Office, the supervisor on duty, or one
                            housekeeper. They are told right away.
                        </DialogDescription>
                        <Form
                            key={formKey}
                            {...StaffRequestController.store.form()}
                            options={{ preserveScroll: true }}
                            onSuccess={() => {
                                setFormKey((key) => key + 1);
                                setSide('');
                                setComposeOpen(false);
                            }}
                            className="grid grid-cols-1 gap-4 md:grid-cols-2 [&>div]:grid-cols-1"
                        >
                            {({ processing, errors: formErrors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="to_side">To</Label>
                                        <select
                                            id="to_side"
                                            name="to_side"
                                            required
                                            value={side}
                                            onChange={(event) =>
                                                setSide(event.target.value)
                                            }
                                            className={fieldClass}
                                        >
                                            <option value="" disabled>
                                                Choose a side
                                            </option>
                                            <option value="front_office">
                                                Front Office
                                            </option>
                                            <option value="housekeeping">
                                                Housekeeping
                                            </option>
                                        </select>
                                        <InputError
                                            message={formErrors.to_side}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="to_user_id">
                                            Person (optional)
                                        </Label>
                                        <select
                                            id="to_user_id"
                                            name="to_user_id"
                                            defaultValue=""
                                            className={fieldClass}
                                        >
                                            <option value="">
                                                Whoever is on duty
                                            </option>
                                            {people
                                                .filter(
                                                    (person) =>
                                                        side === '' ||
                                                        person.side === side,
                                                )
                                                .map((person) => (
                                                    <option
                                                        key={person.id}
                                                        value={person.id}
                                                    >
                                                        {person.name}
                                                    </option>
                                                ))}
                                        </select>
                                        <InputError
                                            message={formErrors.to_user_id}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="room_id">
                                            Room (optional)
                                        </Label>
                                        <select
                                            id="room_id"
                                            name="room_id"
                                            defaultValue=""
                                            className={fieldClass}
                                        >
                                            <option value="">No room</option>
                                            {rooms.map((room) => (
                                                <option
                                                    key={room.id}
                                                    value={room.id}
                                                >
                                                    {room.number}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={formErrors.room_id}
                                        />
                                    </div>

                                    {housekeepers.length > 0 && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="on_behalf_of_id">
                                                Sent for (optional)
                                            </Label>
                                            <select
                                                id="on_behalf_of_id"
                                                name="on_behalf_of_id"
                                                defaultValue=""
                                                className={fieldClass}
                                            >
                                                <option value="">Myself</option>
                                                {housekeepers.map(
                                                    (housekeeper) => (
                                                        <option
                                                            key={housekeeper.id}
                                                            value={
                                                                housekeeper.id
                                                            }
                                                        >
                                                            {housekeeper.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            <InputError
                                                message={
                                                    formErrors.on_behalf_of_id
                                                }
                                            />
                                        </div>
                                    )}

                                    <div className="grid gap-2 md:col-span-2">
                                        <Label htmlFor="message">Message</Label>
                                        <textarea
                                            id="message"
                                            name="message"
                                            required
                                            maxLength={500}
                                            rows={3}
                                            className={fieldClass}
                                        />
                                        <InputError
                                            message={formErrors.message}
                                        />
                                    </div>

                                    <Button
                                        type="submit"
                                        className="justify-self-start"
                                        disabled={processing}
                                    >
                                        Send request
                                    </Button>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>

                <div
                    role="tablist"
                    aria-label="Requests"
                    className="mb-4 flex gap-2"
                >
                    {(['received', 'sent'] as const).map((tab) => (
                        <Button
                            key={tab}
                            role="tab"
                            aria-selected={filters.tab === tab}
                            variant={
                                filters.tab === tab ? 'default' : 'outline'
                            }
                            onClick={() => filter({ tab })}
                        >
                            {tab === 'received' ? 'Received' : 'Sent'}
                        </Button>
                    ))}
                </div>

                <div className="mb-4 flex items-center gap-2">
                    <Label htmlFor="filter-status">Status</Label>
                    <select
                        id="filter-status"
                        value={filters.status}
                        onChange={(event) =>
                            filter({ status: event.target.value })
                        }
                        className={fieldClass}
                    >
                        <option value="">All</option>
                        <option value="open">Open</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="done">Done</option>
                        <option value="declined">Declined</option>
                    </select>
                </div>

                <ul className={cn(surfaceClass, 'divide-y')}>
                    {requests.data.map((item) => (
                        <li key={item.id} className="p-4">
                            <div className="mb-2 flex flex-wrap items-baseline gap-x-4">
                                <span className="font-medium">
                                    {item.from}
                                    {item.on_behalf_of &&
                                        ` for ${item.on_behalf_of}`}
                                    {' to '}
                                    {item.to_user ?? sideLabels[item.to_side]}
                                </span>
                                <span className="text-sm">
                                    {statusLabels[item.status]}
                                </span>
                                {item.room && (
                                    <span className="text-sm text-muted-foreground">
                                        Room {item.room}
                                    </span>
                                )}
                            </div>
                            <p className="mb-2 whitespace-pre-wrap">
                                {item.message}
                            </p>
                            <p className="mb-2 text-sm text-muted-foreground">
                                Sent {formatTime(item.created_at)}
                                {item.confirmed_by &&
                                    `, ${item.status === 'declined' ? 'declined' : 'confirmed'} by ${item.confirmed_by} on ${formatTime(item.confirmed_at)}`}
                                {item.done_by &&
                                    `, done by ${item.done_by} on ${formatTime(item.done_at)}`}
                            </p>
                            {item.reply && (
                                <p
                                    className={cn(
                                        'mb-2 rounded-md px-3 py-2 text-sm',
                                        item.status === 'declined'
                                            ? 'bg-hms-urgent/10 text-hms-urgent'
                                            : 'bg-hms-ready/10 text-hms-ready',
                                    )}
                                >
                                    {item.status === 'declined'
                                        ? 'Declined: '
                                        : 'Reply: '}
                                    {item.reply}
                                </p>
                            )}
                            {item.can_confirm && <Answer id={item.id} />}
                            {item.can_complete && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        act(
                                            StaffRequestController.complete.url(
                                                item.id,
                                            ),
                                        )
                                    }
                                >
                                    Mark done
                                </Button>
                            )}
                        </li>
                    ))}
                    {requests.data.length === 0 && (
                        <li className="p-4 text-sm text-muted-foreground">
                            No requests to show.
                        </li>
                    )}
                </ul>

                <PageLinks pages={requests} />
            </Page>
        </>
    );
}

/**
 * Confirm with an optional reply ("OK, please pick up at Front Office") or decline with a reason.
 * The sender sees the answer on their tablet.
 */
function Answer({ id }: { id: number }) {
    const [reply, setReply] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const send = (decline: boolean) => {
        if (decline && reply.trim() === '') {
            setError('Say why you decline it.');

            return;
        }

        setError(null);
        router.post(
            decline
                ? StaffRequestController.decline.url(id)
                : StaffRequestController.confirm.url(id),
            { reply: reply.trim() || null },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: (errors) =>
                    setError(Object.values(errors).join(' ') || null),
            },
        );
    };

    return (
        <div className="mb-2 grid gap-2">
            <div className="flex flex-wrap items-center gap-2">
                <input
                    value={reply}
                    onChange={(event) => {
                        setReply(event.target.value);
                        setError(null);
                    }}
                    maxLength={500}
                    placeholder="Reply (optional), e.g. OK, please pick up at Front Office"
                    aria-label="Reply to this request"
                    className={cn(fieldClass, 'min-w-64 flex-1')}
                />
                <Button disabled={busy} onClick={() => send(false)}>
                    Confirm
                </Button>
                <Button
                    variant="outline"
                    disabled={busy}
                    className="border-hms-urgent text-hms-urgent hover:bg-hms-urgent hover:text-white"
                    onClick={() => send(true)}
                >
                    Decline
                </Button>
            </div>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
