import { Head, Link, usePoll } from '@inertiajs/react';
import { Camera, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ProofLineText, proofLines } from '@/components/hms/room-cubby';
import { RoomPlate } from '@/components/hms/room-plate';
import { StatusFob } from '@/components/hms/status-fob';
import { buttonVariants } from '@/components/ui/button';
import { formatAgo, formatClock, formatStamp } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as inspectionsIndex } from '@/routes/inspections';
import { index as roomsIndex } from '@/routes/rooms';
import type { RoomCard } from '@/types/hms';

type TimedInPerson = { id: number; name: string; since: string };

type ActiveRoom = RoomCard & { taskStatus: 'cleaning' | 'inspection' };

type Props = {
    activeRooms: ActiveRoom[];
    occupancy: { occupied: number; total: number; percent: number };
    ready: number;
    notReady: number;
    urgentRooms: RoomCard[];
    openProblems: {
        id: number;
        roomId: number;
        roomNumber: string;
        description: string;
        reportedAt: string;
        photoCount: number;
    }[];
    housekeepersOnShift: TimedInPerson[];
    supervisorsOnDuty: TimedInPerson[];
};

const DASHBOARD_PROPS = [
    'activeRooms',
    'occupancy',
    'ready',
    'notReady',
    'urgentRooms',
    'openProblems',
    'housekeepersOnShift',
    'supervisorsOnDuty',
];

const roomLink = (id: number) => roomsIndex({ query: { room: id } });

export default function Dashboard({
    occupancy,
    ready,
    notReady,
    urgentRooms,
    openProblems,
    housekeepersOnShift,
    supervisorsOnDuty,
    activeRooms,
}: Props) {
    const [now, setNow] = useState(() => new Date());

    usePoll(7000, { only: DASHBOARD_PROPS });

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [urgentRooms, openProblems]);

    const waiting = activeRooms.filter(
        (room) => room.taskStatus === 'inspection',
    ).length;
    const cleaning = activeRooms.length - waiting;

    return (
        <>
            <Head title="Dashboard" />
            <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <h1 className="mb-4 text-xl font-semibold">Dashboard</h1>

                <section
                    aria-label="Hotel at a glance"
                    className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6"
                >
                    <Kpi
                        label="Occupancy"
                        value={`${occupancy.percent}%`}
                        note={`${occupancy.occupied} of ${occupancy.total} rooms`}
                        bar={occupancy.percent}
                    />
                    <Kpi
                        label="Ready"
                        value={ready}
                        note={`${notReady} not ready yet`}
                        tone="bg-hms-ready"
                    />
                    <Kpi
                        label="Cleaning now"
                        value={cleaning}
                        note={`${housekeepersOnShift.length} housekeepers on shift`}
                        tone="bg-hms-cleaning"
                    />
                    <Kpi
                        label="Waiting inspection"
                        value={waiting}
                        note={waiting > 0 ? 'Inspect below' : 'All caught up'}
                        tone="bg-hms-inspection"
                    />
                    <Kpi
                        label="Urgent"
                        value={urgentRooms.length}
                        note={
                            urgentRooms.length > 0 ? 'Guests waiting' : 'None'
                        }
                        tone="bg-hms-urgent"
                    />
                    <Kpi
                        label="Open problems"
                        value={openProblems.length}
                        note={
                            openProblems.length > 0 ? 'See list below' : 'None'
                        }
                        tone="bg-hms-dirty"
                    />
                </section>

                <div className="mb-6 grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <ActiveRooms rooms={activeRooms} now={now} />
                    <OnDuty
                        supervisors={supervisorsOnDuty}
                        housekeepers={housekeepersOnShift}
                        now={now}
                    />
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <section aria-labelledby="urgent-heading">
                        <h2
                            id="urgent-heading"
                            className="mb-2 flex items-baseline gap-2 text-base font-semibold"
                        >
                            Urgent requests
                            <span className="text-sm font-normal text-muted-foreground tabular-nums">
                                {urgentRooms.length} open
                            </span>
                        </h2>
                        {urgentRooms.length === 0 ? (
                            <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                                No urgent requests. Raise one from a room on the
                                Rooms board when a guest is waiting.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border rounded-[10px] border bg-card">
                                {urgentRooms.map((room) => {
                                    const [first, second] = proofLines(
                                        room,
                                        now,
                                    );

                                    return (
                                        <li key={room.id}>
                                            <Link
                                                href={roomLink(room.id)}
                                                className="flex min-h-14 flex-wrap items-center gap-3 px-4 py-2 hover:bg-accent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                                            >
                                                <RoomPlate
                                                    number={room.number}
                                                />
                                                <StatusFob
                                                    status={room.status}
                                                    urgent
                                                />
                                                <span className="min-w-36 flex-1 text-sm">
                                                    <ProofLineText
                                                        line={first}
                                                        className="font-semibold"
                                                    />
                                                    <ProofLineText
                                                        line={second}
                                                        className="text-muted-foreground"
                                                    />
                                                    {(room.urgentNote ||
                                                        room.urgentUntil) && (
                                                        <span className="block text-hms-urgent">
                                                            {room.urgentNote}
                                                            {room.urgentNote &&
                                                                room.urgentUntil &&
                                                                ' · '}
                                                            {room.urgentUntil &&
                                                                `needed by ${formatClock(new Date(room.urgentUntil))}`}
                                                        </span>
                                                    )}
                                                </span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>

                    <section aria-labelledby="problems-heading">
                        <h2
                            id="problems-heading"
                            className="mb-2 flex items-baseline gap-2 text-base font-semibold"
                        >
                            Open problem reports
                            <span className="text-sm font-normal text-muted-foreground tabular-nums">
                                {openProblems.length} open
                            </span>
                        </h2>
                        {openProblems.length === 0 ? (
                            <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                                No open problem reports.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border rounded-[10px] border bg-card">
                                {openProblems.map((problem) => (
                                    <li key={problem.id}>
                                        <Link
                                            href={roomLink(problem.roomId)}
                                            className="flex min-h-14 items-center gap-3 px-4 py-2 hover:bg-accent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                                        >
                                            <RoomPlate
                                                number={problem.roomNumber}
                                            />
                                            <TriangleAlert
                                                className="size-4 shrink-0 text-hms-dirty"
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0 flex-1 text-sm sm:truncate">
                                                {problem.description}
                                            </span>
                                            {problem.photoCount > 0 && (
                                                <span className="flex items-center gap-1 text-xs text-muted-foreground tabular-nums">
                                                    <Camera
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    {problem.photoCount}
                                                    <span className="sr-only">
                                                        {' '}
                                                        photos
                                                    </span>
                                                </span>
                                            )}
                                            <span className="shrink-0 text-xs text-muted-foreground">
                                                {formatAgo(
                                                    problem.reportedAt,
                                                    now,
                                                )}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};

/** Rooms being cleaned or waiting for inspection, with the next step one click away. */
function ActiveRooms({ rooms, now }: { rooms: ActiveRoom[]; now: Date }) {
    const waiting = rooms.filter((room) => room.taskStatus === 'inspection');

    return (
        <section aria-labelledby="active-heading">
            <h2
                id="active-heading"
                className="mb-2 flex flex-wrap items-baseline gap-2 text-base font-semibold"
            >
                Housekeeping now
                <span className="text-sm font-normal text-muted-foreground tabular-nums">
                    {rooms.length - waiting.length} cleaning · {waiting.length}{' '}
                    waiting inspection
                </span>
            </h2>
            {rooms.length === 0 ? (
                <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                    No rooms are being cleaned or waiting for inspection.
                </p>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                    {rooms.map((room) => {
                        const [first, second] = proofLines(room, now);
                        const inspect = room.taskStatus === 'inspection';

                        return (
                            <li
                                key={room.id}
                                className={cn(
                                    'flex flex-col gap-3 rounded-[10px] border bg-card p-4',
                                    inspect && 'border-hms-inspection/60',
                                )}
                            >
                                <div className="flex flex-wrap items-center gap-3">
                                    <RoomPlate number={room.number} />
                                    <StatusFob
                                        status={
                                            inspect ? 'inspection' : 'cleaning'
                                        }
                                        urgent={room.isUrgent}
                                    />
                                </div>
                                <p className="text-sm">
                                    <ProofLineText
                                        line={first}
                                        className="font-semibold"
                                    />
                                    <ProofLineText
                                        line={second}
                                        className="text-muted-foreground"
                                    />
                                </p>
                                <div className="mt-auto flex flex-wrap gap-2">
                                    {inspect ? (
                                        <Link
                                            href={`${inspectionsIndex.url({ query: { all: 1 } })}#room-${room.id}`}
                                            className={buttonVariants({
                                                className: 'h-11 px-5',
                                            })}
                                        >
                                            Inspect room {room.number}
                                        </Link>
                                    ) : (
                                        <Link
                                            href={roomLink(room.id)}
                                            className={buttonVariants({
                                                variant: 'outline',
                                                className: 'h-11 px-4',
                                            })}
                                        >
                                            View progress
                                        </Link>
                                    )}
                                    {inspect && (
                                        <Link
                                            href={roomLink(room.id)}
                                            className={buttonVariants({
                                                variant: 'ghost',
                                                className: 'h-11',
                                            })}
                                        >
                                            Room details
                                        </Link>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

/** One number at a glance, with a coloured edge so each kind reads at once. */
function Kpi({
    label,
    value,
    note,
    tone = 'bg-hms-brass',
    bar,
}: {
    label: string;
    value: number | string;
    note: string;
    tone?: string;
    bar?: number;
}) {
    return (
        <div className="relative overflow-hidden rounded-[10px] border bg-card px-4 py-3">
            <span
                aria-hidden="true"
                className={cn('absolute inset-y-0 left-0 w-1', tone)}
            />
            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <p className="mt-1 font-display text-3xl leading-none font-extrabold tabular-nums">
                {value}
            </p>
            {bar !== undefined && (
                <div
                    role="img"
                    aria-label={`${bar}% occupied`}
                    className="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full rounded-full bg-hms-occupied transition-[width] duration-700"
                        style={{ width: `${bar}%` }}
                    />
                </div>
            )}
            <p className="mt-1.5 truncate text-xs text-muted-foreground tabular-nums">
                {note}
            </p>
        </div>
    );
}

/** Who is timed in now: supervisors first, then housekeepers. */
function OnDuty({
    supervisors,
    housekeepers,
    now,
}: {
    supervisors: TimedInPerson[];
    housekeepers: TimedInPerson[];
    now: Date;
}) {
    const group = (title: string, people: TimedInPerson[], empty: string) => (
        <div>
            <p className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {title} · {people.length}
            </p>
            {people.length === 0 ? (
                <p className="py-1 text-sm text-muted-foreground">{empty}</p>
            ) : (
                <ul className="divide-y divide-border">
                    {people.map((person) => (
                        <li
                            key={person.id}
                            className="flex min-h-10 items-center justify-between gap-3 py-1.5 text-sm"
                        >
                            <span className="min-w-0 truncate font-medium">
                                {person.name}
                            </span>
                            <span className="shrink-0 text-muted-foreground tabular-nums">
                                since {formatStamp(person.since, now)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );

    return (
        <section aria-labelledby="duty-heading">
            <h2 id="duty-heading" className="mb-2 text-base font-semibold">
                On duty
            </h2>
            <div className="grid gap-4 rounded-[10px] border bg-card p-4">
                {group(
                    'Supervisors',
                    supervisors,
                    'None. Front Office covers inspections.',
                )}
                {group('Housekeepers', housekeepers, 'Nobody is timed in.')}
            </div>
        </section>
    );
}
