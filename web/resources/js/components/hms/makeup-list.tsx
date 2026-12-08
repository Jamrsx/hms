import { Link } from '@inertiajs/react';
import { RoomPlate } from '@/components/hms/room-plate';
import { cn } from '@/lib/utils';
import { index as roomsIndex } from '@/routes/rooms';

export type MakeupRow = {
    id: number;
    roomId: number;
    room: string;
    housekeeper: string;
    status: 'assigned' | 'cleaning' | 'inspection' | 'approved' | 'refused';
    label: string;
};

const TONES: Record<MakeupRow['status'], string> = {
    assigned: 'bg-hms-brass/15 text-hms-brass-ink',
    cleaning: 'bg-hms-cleaning/15 text-hms-cleaning',
    inspection: 'bg-hms-inspection/15 text-hms-inspection',
    approved: 'bg-hms-ready/15 text-hms-ready',
    refused: 'bg-muted text-muted-foreground',
};

/**
 * Today's make-up rooms (assigned every morning at 8 AM to each floor's housekeeper) and whether the
 * guest took it, is being cleaned, or declined.
 */
export function MakeupList({ rows }: { rows: MakeupRow[] }) {
    const declined = rows.filter((row) => row.status === 'refused').length;
    const done = rows.filter((row) => row.status === 'approved').length;

    return (
        <section aria-labelledby="makeup-heading" className="mb-8">
            <h2
                id="makeup-heading"
                className="mb-2 flex flex-wrap items-baseline gap-2 text-base font-semibold"
            >
                Make-up today
                <span className="text-sm font-normal text-muted-foreground tabular-nums">
                    {rows.length} rooms · {done} done · {declined} declined
                </span>
            </h2>
            {rows.length === 0 ? (
                <p className="rounded-[10px] border border-dashed bg-card px-4 py-6 text-sm text-muted-foreground">
                    No make-up rooms yet today. Occupied rooms are given to
                    their floor's housekeeper every morning at 8 AM (Setup →
                    Floors).
                </p>
            ) : (
                <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                    {rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={roomsIndex({
                                    query: { room: row.roomId },
                                })}
                                className="flex items-center gap-3 rounded-[10px] border bg-card px-3 py-2.5 hover:bg-accent"
                            >
                                <RoomPlate number={row.room} />
                                <span className="min-w-0 flex-1 truncate text-sm">
                                    {row.housekeeper}
                                </span>
                                <span
                                    className={cn(
                                        'shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                        TONES[row.status],
                                    )}
                                >
                                    {row.label}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
