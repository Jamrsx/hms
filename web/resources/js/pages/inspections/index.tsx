import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { RoomPlate } from '@/components/hms/room-plate';
import { postAction, SendBackDialog } from '@/components/hms/room-panel';
import { StatusFob } from '@/components/hms/status-fob';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatAgo } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { index as inspectionsIndex } from '@/routes/inspections';
import { index as roomsIndex } from '@/routes/rooms';
import { approve } from '@/routes/tasks';
import type { InspectionRoom } from '@/types/hms';

type Props = {
    rooms: InspectionRoom[];
    all: boolean;
    canFilter: boolean;
};

const POLLED = ['rooms'] as const;

const toggleClass = (active: boolean) =>
    cn(
        'inline-flex h-11 items-center rounded-md border px-4 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
        active
            ? 'border-hms-walnut bg-hms-walnut text-hms-shell-ink'
            : 'border-input bg-card hover:bg-accent',
    );

export default function InspectionsIndex({ rooms, all, canFilter }: Props) {
    const { errors } = usePage().props as {
        errors: Record<string, string | undefined>;
    };
    const [now, setNow] = useState(() => new Date());
    const [busy, setBusy] = useState<number | null>(null);
    // The room as the user saw it when opening the dialog.
    const [sendBack, setSendBack] = useState<InspectionRoom | null>(null);
    const [sendBackOpen, setSendBackOpen] = useState(false);

    const { stop, start } = usePoll(7000, { only: [...POLLED] });

    // Never refresh under an open dialog: it acts on what the user saw.
    useEffect(() => {
        if (sendBackOpen) {
            stop();
        } else {
            start();
        }
    }, [sendBackOpen, stop, start]);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [rooms]);

    const approveRoom = (room: InspectionRoom) =>
        postAction(
            approve.url(room.taskId),
            { expected_status: room.status },
            { reload: POLLED },
            (value) => setBusy(value ? room.id : null),
        );

    const show = (everything: boolean) =>
        router.get(
            inspectionsIndex.url({
                query: { all: everything ? 1 : undefined },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title="Inspections" />
            <div className="mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <div className="mb-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                    <div>
                        <h1 className="text-xl font-semibold">Inspections</h1>
                        <p className="text-sm text-muted-foreground">
                            {rooms.length}{' '}
                            {rooms.length === 1 ? 'room' : 'rooms'} waiting
                            {canFilter && !all && ' from your team'}
                        </p>
                    </div>
                    {canFilter && (
                        <div
                            className="flex gap-2"
                            role="group"
                            aria-label="Whose rooms"
                        >
                            <button
                                type="button"
                                aria-pressed={!all}
                                onClick={() => show(false)}
                                className={toggleClass(!all)}
                            >
                                My team
                            </button>
                            <button
                                type="button"
                                aria-pressed={all}
                                onClick={() => show(true)}
                                className={toggleClass(all)}
                            >
                                All rooms
                            </button>
                        </div>
                    )}
                </div>

                {errors.room && !sendBackOpen && (
                    <p
                        role="alert"
                        className="mb-3 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.room}
                    </p>
                )}

                {rooms.length === 0 ? (
                    <p className="rounded-[10px] border border-dashed bg-card px-6 py-10 text-center text-sm">
                        {canFilter && !all
                            ? 'No rooms from your team are waiting for inspection.'
                            : 'No rooms are waiting for inspection.'}
                    </p>
                ) : (
                    <ul className="divide-y divide-border rounded-[10px] border bg-card">
                        {rooms.map((room) => (
                            <li
                                key={room.id}
                                className="flex min-h-16 flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3 lg:flex-nowrap"
                            >
                                <RoomPlate number={room.number} />
                                <StatusFob
                                    status={room.status}
                                    urgent={room.isUrgent}
                                />
                                {room.taskType === 'stay_over' && (
                                    <span className="text-sm font-semibold">
                                        Stay-over clean
                                    </span>
                                )}
                                <span className="min-w-56 flex-1 text-sm lg:min-w-40">
                                    <span className="font-semibold">
                                        {room.housekeeper ?? 'Housekeeper'}
                                    </span>{' '}
                                    finished
                                    {room.lastChange &&
                                        ` ${formatAgo(room.lastChange.at, now)}`}
                                    <span className="block text-muted-foreground">
                                        {room.category ?? 'No category'}
                                        {room.hasOpenProblem &&
                                            ' · open problem report'}
                                    </span>
                                </span>
                                <div className="flex w-full flex-wrap gap-2 lg:w-auto lg:shrink-0 lg:flex-nowrap">
                                    <Link
                                        href={roomsIndex({
                                            query: { room: room.id },
                                        })}
                                        className={buttonVariants({
                                            variant: 'outline',
                                        })}
                                    >
                                        Open room {room.number}
                                    </Link>
                                    <Button
                                        variant="outline"
                                        className="h-11 px-4"
                                        onClick={() => {
                                            setSendBack(room);
                                            setSendBackOpen(true);
                                        }}
                                    >
                                        Send back {room.number}
                                    </Button>
                                    <Button
                                        className="h-11 px-5"
                                        disabled={busy === room.id}
                                        onClick={() => approveRoom(room)}
                                    >
                                        Approve {room.number}
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {sendBack && (
                <SendBackDialog
                    open={sendBackOpen}
                    onOpenChange={setSendBackOpen}
                    room={sendBack}
                    taskId={sendBack.taskId}
                    housekeeper={sendBack.housekeeper ?? 'the housekeeper'}
                    reload={POLLED}
                />
            )}
        </>
    );
}

InspectionsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Inspections',
            href: inspectionsIndex(),
        },
    ],
};
