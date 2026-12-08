import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { MakeupList, type MakeupRow } from '@/components/hms/makeup-list';
import { useEffect, useState } from 'react';
import { CurrentRoom } from '@/components/hms/current-room';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatAgo, formatStamp } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { index as roomsIndex } from '@/routes/rooms';
import { timeIn, timeOut } from '@/routes/shifts';
import { index as teamIndex } from '@/routes/team';
import type { WorkerRow } from '@/types/hms';

type TeamRow = WorkerRow & { canTime: boolean };

type Props = {
    me: { onShift: boolean; since: string | null };
    team: TeamRow[];
    covering: TeamRow[];
    makeup: MakeupRow[];
};

const POLLED = ['me', 'team', 'covering', 'makeup'] as const;

function WorkerList({
    rows,
    now,
    busy,
    onTime,
}: {
    rows: TeamRow[];
    now: Date;
    busy: number | null;
    onTime: (row: TeamRow) => void;
}) {
    return (
        <ul className="divide-y divide-border rounded-[10px] border bg-card">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className={cn(
                        'grid grid-cols-1 gap-x-6 gap-y-3 px-4 py-3 sm:grid-cols-[minmax(12rem,1fr)_minmax(0,auto)] lg:grid-cols-[minmax(0,11rem)_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,17rem)]',
                        !row.onShift && 'bg-hms-ground/60',
                    )}
                >
                    <div>
                        <p className="font-semibold">{row.name}</p>
                        <p className="text-sm text-muted-foreground">
                            {row.onShift && row.since
                                ? `On shift since ${formatStamp(row.since, now)}`
                                : 'Off shift'}
                            {row.supervisor &&
                                !row.canTime &&
                                ` · ${row.supervisor}`}
                        </p>
                    </div>

                    <div className="order-3 flex items-start gap-3 sm:col-span-2 lg:order-none lg:col-span-1">
                        <CurrentRoom
                            room={row.currentRoom}
                            now={now}
                            idle={
                                row.onShift
                                    ? 'Not cleaning a room'
                                    : 'Not on shift'
                            }
                        />
                    </div>

                    <div className="order-4 flex flex-wrap gap-x-6 gap-y-0.5 text-sm tabular-nums sm:col-span-2 lg:order-none lg:col-span-1 lg:block">
                        <p>
                            <span className="text-muted-foreground">
                                Queue{' '}
                            </span>
                            <span className="font-semibold">
                                {row.queue.length > 0
                                    ? row.queue.join(', ')
                                    : 'none'}
                            </span>
                        </p>
                        <p>
                            <span className="font-semibold">
                                {row.doneToday}
                            </span>{' '}
                            approved today
                        </p>
                        <p className="text-muted-foreground">
                            {row.lastRoom
                                ? `Last: room ${row.lastRoom.number}, ${formatAgo(row.lastRoom.at, now)}`
                                : 'No room finished yet'}
                        </p>
                    </div>

                    <div className="order-5 flex flex-wrap items-start gap-2 sm:order-2 sm:justify-end lg:order-none">
                        {row.currentRoom && (
                            <Link
                                href={roomsIndex({
                                    query: { room: row.currentRoom.id },
                                })}
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                Open room {row.currentRoom.number}
                            </Link>
                        )}
                        {row.canTime && (
                            <div className="grid gap-1">
                                <Button
                                    variant={
                                        row.onShift ? 'outline' : 'default'
                                    }
                                    className="h-auto min-h-11 whitespace-normal"
                                    disabled={
                                        busy === row.id ||
                                        (row.onShift &&
                                            row.currentRoom !== null)
                                    }
                                    aria-describedby={
                                        row.currentRoom
                                            ? `finish-first-${row.id}`
                                            : undefined
                                    }
                                    onClick={() => onTime(row)}
                                >
                                    {row.onShift
                                        ? `Time out ${row.name}`
                                        : `Time in ${row.name}`}
                                </Button>
                                {row.onShift && row.currentRoom && (
                                    <span
                                        id={`finish-first-${row.id}`}
                                        className="text-xs text-muted-foreground"
                                    >
                                        Finish room {row.currentRoom.number}{' '}
                                        first.
                                    </span>
                                )}
                            </div>
                        )}
                    </div>
                </li>
            ))}
        </ul>
    );
}

export default function TeamIndex({ me, team, covering, makeup }: Props) {
    const { errors } = usePage().props as {
        errors: Record<string, string | undefined>;
    };
    const [now, setNow] = useState(() => new Date());
    const [busy, setBusy] = useState<number | null>(null);

    usePoll(7000, { only: [...POLLED] });

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [team, covering]);

    const onShift = team.filter((row) => row.onShift).length;

    const time = (row: TeamRow) => {
        router.post(
            (row.onShift ? timeOut : timeIn).url(),
            { user_id: row.id },
            {
                only: [...POLLED],
                preserveScroll: true,
                onStart: () => setBusy(row.id),
                onFinish: () => setBusy(null),
            },
        );
    };

    return (
        <>
            <Head title="Team" />
            <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <h1 className="text-xl font-semibold">Team</h1>
                <p className="mb-4 text-sm text-muted-foreground">
                    {onShift} of {team.length} housekeepers on shift
                </p>

                {errors.shift && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.shift}
                    </p>
                )}

                <section aria-labelledby="team-heading" className="mb-8">
                    <h2 id="team-heading" className="sr-only">
                        My housekeepers
                    </h2>
                    {team.length === 0 ? (
                        <p className="rounded-[10px] border border-dashed bg-card px-6 py-10 text-center text-sm">
                            You have no housekeepers yet. Add them under My
                            housekeepers.
                        </p>
                    ) : (
                        <WorkerList
                            rows={team}
                            now={now}
                            busy={busy}
                            onTime={time}
                        />
                    )}
                </section>

                {me.onShift && (
                    <section aria-labelledby="covering-heading">
                        <h2
                            id="covering-heading"
                            className="mb-1 flex items-baseline gap-2 text-base font-semibold"
                        >
                            Covering
                            <span className="text-sm font-normal text-muted-foreground tabular-nums">
                                {covering.length}
                            </span>
                        </h2>
                        <p className="mb-2 text-sm text-muted-foreground">
                            Housekeepers whose own supervisor is not timed in.
                            Their own supervisor times them in and out.
                        </p>
                        {covering.length === 0 ? (
                            <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                                Every other supervisor is timed in.
                            </p>
                        ) : (
                            <WorkerList
                                rows={covering}
                                now={now}
                                busy={busy}
                                onTime={time}
                            />
                        )}
                    </section>
                )}

                <div className="mt-8">
                    <MakeupList rows={makeup} />
                </div>
            </div>
        </>
    );
}

TeamIndex.layout = {
    breadcrumbs: [
        {
            title: 'Team',
            href: teamIndex(),
        },
    ],
};
