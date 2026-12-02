import { Head, Link, usePoll } from "@inertiajs/react";
import { Camera, TriangleAlert } from "lucide-react";
import { useEffect, useState } from "react";
import { ProofLineText, proofLines } from "@/components/hms/room-cubby";
import { RoomPlate } from "@/components/hms/room-plate";
import { StatusFob } from "@/components/hms/status-fob";
import { buttonVariants } from "@/components/ui/button";
import { formatAgo, formatStamp } from "@/lib/hms";
import { cn } from "@/lib/utils";
import { dashboard } from "@/routes";
import { index as inspectionsIndex } from "@/routes/inspections";
import { index as roomsIndex } from "@/routes/rooms";
import type { RoomCard } from "@/types/hms";

type TimedInPerson = { id: number; name: string; since: string };

type ActiveRoom = RoomCard & { taskStatus: "cleaning" | "inspection" };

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
    "activeRooms",
    "occupancy",
    "ready",
    "notReady",
    "urgentRooms",
    "openProblems",
    "housekeepersOnShift",
    "supervisorsOnDuty",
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

    return (
        <>
            <Head title="Dashboard" />
            <div className="mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <h1 className="mb-4 text-xl font-semibold">Dashboard</h1>

                <section
                    aria-label="Occupancy and readiness"
                    className="mb-6 grid gap-x-10 gap-y-5 rounded-[10px] border bg-card p-5 md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)]"
                >
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Occupancy
                        </p>
                        <p className="font-display text-5xl leading-none font-extrabold tabular-nums">
                            {occupancy.percent}%
                        </p>
                        <div
                            role="img"
                            aria-label={`${occupancy.occupied} of ${occupancy.total} rooms occupied`}
                            className="mt-3 h-2.5 overflow-hidden rounded-sm bg-muted"
                        >
                            <div
                                className="h-full bg-hms-occupied"
                                style={{ width: `${occupancy.percent}%` }}
                            />
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground tabular-nums">
                            {occupancy.occupied} of {occupancy.total} rooms
                            occupied. Out of order rooms are not counted.
                        </p>
                    </div>
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Ready rooms
                        </p>
                        <p className="font-display text-5xl leading-none font-extrabold tabular-nums">
                            {ready}
                        </p>
                        <p className="mt-3 text-sm text-muted-foreground tabular-nums">
                            {notReady} not ready yet: dirty, assigned, cleaning
                            or waiting inspection.
                        </p>
                    </div>
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Housekeepers on shift
                        </p>
                        <p className="font-display text-5xl leading-none font-extrabold tabular-nums">
                            {housekeepersOnShift.length}
                        </p>
                        <p className="mt-3 text-sm text-muted-foreground">
                            {supervisorsOnDuty.length > 0
                                ? `Supervisors on duty: ${supervisorsOnDuty.length}`
                                : "No supervisor on duty. Front Office covers inspections."}
                        </p>
                    </div>
                </section>

                <ActiveRooms rooms={activeRooms} now={now} />

                <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <TimedInList
                        id="supervisors-timed-in"
                        title="Supervisors timed in"
                        empty="No supervisors are timed in."
                        people={supervisorsOnDuty}
                        now={now}
                    />
                    <TimedInList
                        id="housekeepers-timed-in"
                        title="Housekeepers timed in"
                        empty="No housekeepers are timed in."
                        people={housekeepersOnShift}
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
                                                        {" "}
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

function TimedInList({
    id,
    title,
    empty,
    people,
    now,
}: {
    id: string;
    title: string;
    empty: string;
    people: TimedInPerson[];
    now: Date;
}) {
    return (
        <section aria-labelledby={id}>
            <h2
                id={id}
                className="mb-2 flex items-baseline gap-2 text-base font-semibold"
            >
                {title}
                <span className="text-sm font-normal text-muted-foreground tabular-nums">
                    {people.length}
                </span>
            </h2>
            {people.length === 0 ? (
                <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                    {empty}
                </p>
            ) : (
                <ul className="divide-y divide-border rounded-[10px] border bg-card">
                    {people.map((person) => (
                        <li
                            key={person.id}
                            className="flex min-h-14 items-center justify-between gap-4 px-4 py-2"
                        >
                            <span className="min-w-0 font-semibold break-words">
                                {person.name}
                            </span>
                            <span className="shrink-0 text-sm text-muted-foreground tabular-nums">
                                Time in{" "}
                                <span className="font-semibold text-foreground">
                                    {formatStamp(person.since, now)}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: "Dashboard",
            href: dashboard(),
        },
    ],
};

/** Rooms being cleaned or waiting for inspection, with the next step one click away. */
function ActiveRooms({ rooms, now }: { rooms: ActiveRoom[]; now: Date }) {
    const waiting = rooms.filter((room) => room.taskStatus === "inspection");

    return (
        <section aria-labelledby="active-heading" className="mb-6">
            <h2
                id="active-heading"
                className="mb-2 flex flex-wrap items-baseline gap-2 text-base font-semibold"
            >
                Housekeeping now
                <span className="text-sm font-normal text-muted-foreground tabular-nums">
                    {rooms.length - waiting.length} cleaning · {waiting.length}{" "}
                    waiting inspection
                </span>
            </h2>
            {rooms.length === 0 ? (
                <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                    No rooms are being cleaned or waiting for inspection.
                </p>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {rooms.map((room) => {
                        const [first, second] = proofLines(room, now);
                        const inspect = room.taskStatus === "inspection";

                        return (
                            <li
                                key={room.id}
                                className={cn(
                                    "flex flex-col gap-3 rounded-[10px] border bg-card p-4",
                                    inspect && "border-hms-inspection/60",
                                )}
                            >
                                <div className="flex flex-wrap items-center gap-3">
                                    <RoomPlate number={room.number} />
                                    <StatusFob
                                        status={
                                            inspect ? "inspection" : "cleaning"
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
                                                className: "h-11 px-5",
                                            })}
                                        >
                                            Inspect room {room.number}
                                        </Link>
                                    ) : (
                                        <Link
                                            href={roomLink(room.id)}
                                            className={buttonVariants({
                                                variant: "outline",
                                                className: "h-11 px-4",
                                            })}
                                        >
                                            View progress
                                        </Link>
                                    )}
                                    {inspect && (
                                        <Link
                                            href={roomLink(room.id)}
                                            className={buttonVariants({
                                                variant: "ghost",
                                                className: "h-11",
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
