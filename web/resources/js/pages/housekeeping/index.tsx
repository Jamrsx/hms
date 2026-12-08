import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { MakeupList, type MakeupRow } from '@/components/hms/makeup-list';
import { useEffect, useState } from 'react';
import { CurrentRoom } from '@/components/hms/current-room';
import { AssignDialog } from '@/components/hms/room-panel';
import { RoomPlate } from '@/components/hms/room-plate';
import { StatusFob } from '@/components/hms/status-fob';
import { formatAgo, formatStamp } from '@/lib/hms';
import { index as housekeepingIndex } from '@/routes/housekeeping';
import { index as roomsIndex } from '@/routes/rooms';
import { Button, buttonVariants } from '@/components/ui/button';
import type { HousekeeperOption, RoomCard } from '@/types/hms';

type Worker = {
    id: number;
    name: string;
    supervisor: string | null;
    since: string;
    currentRoom: {
        number: string;
        startedAt: string | null;
        etaAt: string | null;
    } | null;
    lastRoom: { number: string; at: string } | null;
    queue: string[];
    doneToday: number;
};

type Props = {
    workers: Worker[];
    inspections: RoomCard[];
    unassigned: RoomCard[];
    assignableHousekeepers: HousekeeperOption[];
    makeup: MakeupRow[];
};

/** Props the screen polls and reloads after an assignment. */
const POLLED = [
    'workers',
    'inspections',
    'unassigned',
    'assignableHousekeepers',
    'makeup',
] as const;

export default function HousekeepingIndex({
    workers,
    inspections,
    unassigned,
    assignableHousekeepers,
    makeup,
}: Props) {
    const { errors } = usePage().props as {
        errors: Record<string, string | undefined>;
    };
    const [now, setNow] = useState(() => new Date());
    const [assignOpen, setAssignOpen] = useState(false);
    // The room as the user saw it when opening the dialog.
    const [assignRoom, setAssignRoom] = useState<RoomCard | null>(null);

    const { stop, start } = usePoll(7000, { only: [...POLLED] });

    // Never refresh under an open dialog: it acts on what the user saw.
    useEffect(() => {
        if (assignOpen) {
            stop();
        } else {
            start();
        }
    }, [assignOpen, stop, start]);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [workers, inspections, unassigned]);

    return (
        <>
            <Head title="Housekeeping" />
            <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <h1 className="text-xl font-semibold">Housekeeping</h1>
                <p className="mb-4 text-sm text-muted-foreground">
                    {workers.length} on shift · {inspections.length} waiting
                    inspection
                </p>

                <section aria-labelledby="workers-heading" className="mb-8">
                    <h2 id="workers-heading" className="sr-only">
                        Housekeepers on shift
                    </h2>
                    {workers.length === 0 ? (
                        <p className="rounded-[10px] border border-dashed bg-card px-6 py-10 text-center text-sm">
                            No housekeepers are timed in. Rooms can be assigned
                            once a housekeeper times in.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border rounded-[10px] border bg-card">
                            {workers.map((worker) => (
                                <li
                                    key={worker.id}
                                    className="grid gap-x-6 gap-y-3 px-4 py-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,12rem)_minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1fr)]"
                                >
                                    <div className="sm:col-span-2 lg:col-span-1">
                                        <p className="font-semibold">
                                            {worker.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {worker.supervisor ??
                                                'No supervisor'}{' '}
                                            · in since{' '}
                                            {formatStamp(worker.since, now)}
                                        </p>
                                    </div>

                                    <div className="flex items-start gap-3 sm:col-span-2 lg:col-span-1">
                                        <CurrentRoom
                                            room={worker.currentRoom}
                                            now={now}
                                            idle="Not cleaning a room"
                                        />
                                    </div>

                                    <div className="text-sm">
                                        <p className="text-muted-foreground">
                                            Queue
                                        </p>
                                        {worker.queue.length > 0 ? (
                                            <p className="font-semibold tabular-nums">
                                                {worker.queue.join(', ')}
                                            </p>
                                        ) : (
                                            <p className="text-muted-foreground">
                                                Nothing queued
                                            </p>
                                        )}
                                    </div>

                                    <div className="text-sm tabular-nums">
                                        <p>
                                            <span className="font-semibold">
                                                {worker.doneToday}
                                            </span>{' '}
                                            approved today
                                        </p>
                                        <p className="text-muted-foreground">
                                            {worker.lastRoom
                                                ? `Last: room ${worker.lastRoom.number}, ${formatAgo(worker.lastRoom.at, now)}`
                                                : 'No room finished yet'}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="unassigned-heading" className="mb-8">
                    <h2
                        id="unassigned-heading"
                        className="mb-2 flex items-baseline gap-2 text-base font-semibold"
                    >
                        Unassigned rooms
                        <span className="text-sm font-normal text-muted-foreground tabular-nums">
                            {unassigned.length}
                        </span>
                    </h2>
                    {(errors.room || errors.housekeeper_id) && !assignOpen && (
                        <p
                            role="alert"
                            className="mb-3 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                        >
                            {errors.room ?? errors.housekeeper_id}
                        </p>
                    )}
                    {unassigned.length === 0 ? (
                        <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                            No dirty rooms are waiting for a housekeeper.
                        </p>
                    ) : (
                        <>
                            {assignableHousekeepers.length === 0 && (
                                <p className="mb-2 text-sm text-muted-foreground">
                                    No housekeeper is timed in, so rooms cannot
                                    be assigned yet.
                                </p>
                            )}
                            <ul className="divide-y divide-border rounded-[10px] border bg-card">
                                {unassigned.map((room) => (
                                    <li
                                        key={room.id}
                                        className="flex min-h-14 flex-wrap items-center gap-3 px-4 py-2"
                                    >
                                        <RoomPlate number={room.number} />
                                        <StatusFob
                                            status={room.status}
                                            urgent={room.isUrgent}
                                        />
                                        <span className="min-w-0 flex-1 text-sm text-muted-foreground">
                                            {room.category ?? 'No category'}
                                            {room.lastChange &&
                                                ` · dirty ${formatAgo(room.lastChange.at, now)}`}
                                        </span>
                                        <Button
                                            variant="outline"
                                            className="h-11 px-4"
                                            disabled={
                                                assignableHousekeepers.length ===
                                                0
                                            }
                                            onClick={() => {
                                                setAssignRoom(room);
                                                setAssignOpen(true);
                                            }}
                                        >
                                            Assign room {room.number}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </section>

                <MakeupList rows={makeup} />

                <section aria-labelledby="inspections-heading">
                    <h2
                        id="inspections-heading"
                        className="mb-2 flex items-baseline gap-2 text-base font-semibold"
                    >
                        Waiting for inspection
                        <span className="text-sm font-normal text-muted-foreground tabular-nums">
                            {inspections.length}
                        </span>
                    </h2>
                    {inspections.length === 0 ? (
                        <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                            No rooms are waiting for inspection.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border rounded-[10px] border bg-card">
                            {inspections.map((room) => (
                                <li
                                    key={room.id}
                                    className="flex min-h-14 flex-wrap items-center gap-3 px-4 py-2"
                                >
                                    <RoomPlate number={room.number} />
                                    <StatusFob status={room.status} />
                                    <span className="min-w-0 flex-1 text-sm">
                                        {room.housekeeper ?? 'Housekeeper'}{' '}
                                        finished
                                        {room.lastChange &&
                                            ` ${formatAgo(room.lastChange.at, now)}`}
                                        {room.isUrgent && (
                                            <span className="ml-2 font-bold text-hms-urgent">
                                                Urgent
                                            </span>
                                        )}
                                    </span>
                                    <Link
                                        href={roomsIndex({
                                            query: { room: room.id },
                                        })}
                                        className={buttonVariants({
                                            variant: 'outline',
                                        })}
                                    >
                                        Review room {room.number}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <AssignDialog
                open={assignOpen}
                onOpenChange={setAssignOpen}
                rooms={assignRoom ? [assignRoom] : []}
                housekeepers={assignableHousekeepers}
                reload={POLLED}
            />
        </>
    );
}

HousekeepingIndex.layout = {
    breadcrumbs: [
        {
            title: 'Housekeeping',
            href: housekeepingIndex(),
        },
    ],
};
