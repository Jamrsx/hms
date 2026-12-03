import { Head, router, usePoll } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatAgo, formatClock, ROOM_STATUS_META } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { index as locationsIndex } from '@/routes/locations';
import type { RoomStatus } from '@/types/hms';

type Floor = {
    id: number;
    name: string;
    rooms: { id: number; number: string; status: RoomStatus }[];
};

type Person = {
    id: number;
    name: string;
    roomId: number | null;
    action: string | null;
    at: string | null;
    stale: boolean;
};

type Ping = { id: number; room: string | null; action: string; at: string };

type Props = {
    floors: Floor[];
    people: Person[];
    personId: number | null;
    trail: Ping[];
    staleMinutes: number;
};

const POLLED = ['people', 'trail'] as const;

const initials = (name: string) =>
    name
        .split(/\s+/)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();

/**
 * Where is everyone: the room each housekeeper last scanned or worked in, on a floor map,
 * with today's trail for the person picked on the right.
 */
export default function LocationsIndex({
    floors,
    people,
    personId,
    trail,
    staleMinutes,
}: Props) {
    const [now, setNow] = useState(() => new Date());

    usePoll(10000, { only: [...POLLED] });

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [people]);

    const here = (roomId: number) =>
        people.filter((person) => person.roomId === roomId);
    const picked = people.find((person) => person.id === personId) ?? null;

    const pick = (id: number) =>
        router.get(
            locationsIndex.url({ query: { person: id } }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['personId', 'trail'],
            },
        );

    return (
        <>
            <Head title="Where is everyone" />
            <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <div className="mb-4">
                    <h1 className="text-xl font-semibold">Where is everyone</h1>
                    <p className="text-sm text-muted-foreground">
                        The room each housekeeper last scanned or worked in,
                        from the app. Grey means no check-in for {staleMinutes}{' '}
                        minutes.
                    </p>
                </div>

                <div className="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <section aria-label="Floor map" className="grid gap-4">
                        {floors.map((floor) => (
                            <div
                                key={floor.id}
                                className="rounded-[10px] border bg-card p-4"
                            >
                                <p className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    {floor.name}
                                </p>
                                <ul className="grid grid-cols-[repeat(auto-fill,minmax(88px,1fr))] gap-2">
                                    {floor.rooms.map((room) => {
                                        const who = here(room.id);

                                        return (
                                            <li
                                                key={room.id}
                                                className={cn(
                                                    'relative flex min-h-20 flex-col items-center justify-center gap-1 rounded-lg border bg-background p-2 text-center',
                                                    who.length > 0 &&
                                                        'border-hms-brass bg-hms-brass/10',
                                                )}
                                            >
                                                <span className="font-display text-lg leading-none font-extrabold tabular-nums">
                                                    {room.number}
                                                </span>
                                                <span
                                                    className="text-[11px] text-muted-foreground"
                                                    title={
                                                        ROOM_STATUS_META[
                                                            room.status
                                                        ].label
                                                    }
                                                >
                                                    {
                                                        ROOM_STATUS_META[
                                                            room.status
                                                        ].label
                                                    }
                                                </span>
                                                {who.length > 0 && (
                                                    <span className="flex flex-wrap justify-center gap-1">
                                                        {who.map((person) => (
                                                            <button
                                                                key={person.id}
                                                                type="button"
                                                                onClick={() =>
                                                                    pick(
                                                                        person.id,
                                                                    )
                                                                }
                                                                title={
                                                                    person.name
                                                                }
                                                                aria-label={`${person.name}, ${person.action ?? ''}`}
                                                                className={cn(
                                                                    'flex size-7 items-center justify-center rounded-full text-[11px] font-bold text-white ring-2 ring-card',
                                                                    person.stale
                                                                        ? 'bg-muted-foreground/60'
                                                                        : 'bg-hms-walnut',
                                                                )}
                                                            >
                                                                {initials(
                                                                    person.name,
                                                                )}
                                                            </button>
                                                        ))}
                                                    </span>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ))}
                    </section>

                    <aside className="grid content-start gap-4">
                        <section
                            aria-labelledby="people-heading"
                            className="rounded-[10px] border bg-card"
                        >
                            <h2
                                id="people-heading"
                                className="border-b px-4 py-3 text-sm font-semibold"
                            >
                                On shift · {people.length}
                            </h2>
                            {people.length === 0 ? (
                                <p className="px-4 py-6 text-sm text-muted-foreground">
                                    Nobody is timed in.
                                </p>
                            ) : (
                                <ul className="divide-y">
                                    {people.map((person) => (
                                        <li key={person.id}>
                                            <button
                                                type="button"
                                                onClick={() => pick(person.id)}
                                                aria-pressed={
                                                    person.id === personId
                                                }
                                                className={cn(
                                                    'flex w-full items-center gap-3 px-4 py-2.5 text-left hover:bg-accent',
                                                    person.id === personId &&
                                                        'bg-accent',
                                                )}
                                            >
                                                <span
                                                    className={cn(
                                                        'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold text-white',
                                                        person.stale
                                                            ? 'bg-muted-foreground/60'
                                                            : 'bg-hms-walnut',
                                                    )}
                                                >
                                                    {initials(person.name)}
                                                </span>
                                                <span className="min-w-0 flex-1 text-sm">
                                                    <span className="block truncate font-medium">
                                                        {person.name}
                                                    </span>
                                                    <span
                                                        className={cn(
                                                            'block truncate',
                                                            person.stale
                                                                ? 'text-muted-foreground'
                                                                : 'text-foreground/80',
                                                        )}
                                                    >
                                                        {person.at
                                                            ? `${place(floors, person.roomId)} · ${formatAgo(person.at, now)}`
                                                            : 'No check-in today'}
                                                    </span>
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        {picked && (
                            <section
                                aria-labelledby="trail-heading"
                                className="rounded-[10px] border bg-card p-4"
                            >
                                <h2
                                    id="trail-heading"
                                    className="mb-3 text-sm font-semibold"
                                >
                                    {picked.name} today
                                </h2>
                                {trail.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        No check-ins yet today.
                                    </p>
                                ) : (
                                    <ol className="relative grid gap-3 border-l pl-4">
                                        {trail
                                            .slice()
                                            .reverse()
                                            .map((ping) => (
                                                <li
                                                    key={ping.id}
                                                    className="relative text-sm"
                                                >
                                                    <span
                                                        aria-hidden="true"
                                                        className="absolute top-1.5 -left-[21px] size-2.5 rounded-full bg-hms-brass ring-2 ring-card"
                                                    />
                                                    <span className="font-medium tabular-nums">
                                                        {formatClock(
                                                            new Date(ping.at),
                                                        )}
                                                    </span>{' '}
                                                    {ping.action}
                                                    {ping.room && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            · Room {ping.room}
                                                        </span>
                                                    )}
                                                </li>
                                            ))}
                                    </ol>
                                )}
                            </section>
                        )}

                        <p className="flex items-start gap-2 text-xs text-muted-foreground">
                            <MapPin
                                className="mt-0.5 size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            Based on room QR scans and app steps, not GPS:
                            inside a building GPS can't tell rooms or floors
                            apart.
                        </p>
                    </aside>
                </div>
            </div>
        </>
    );
}

/** "Room 4" for a check-in at a room, or "In the app" for time in and other steps without a room. */
function place(floors: Floor[], roomId: number | null): string {
    if (roomId === null) {
        return 'In the app';
    }

    const room = floors
        .flatMap((floor) => floor.rooms)
        .find((item) => item.id === roomId);

    return room ? `Room ${room.number}` : 'A room';
}

LocationsIndex.layout = {
    breadcrumbs: [{ title: 'Where is everyone', href: locationsIndex() }],
};
