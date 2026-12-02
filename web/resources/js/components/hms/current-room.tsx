import { RoomPlate } from '@/components/hms/room-plate';
import { formatAgo, formatEta } from '@/lib/hms';
import { cn } from '@/lib/utils';

type Props = {
    room: {
        number: string;
        startedAt: string | null;
        etaAt: string | null;
    } | null;
    now: Date;
    /** Shown when the housekeeper is not cleaning. */
    idle: string;
};

/**
 * The room a housekeeper is cleaning, with a bar for the time used against their ETA: brass while on time,
 * red once late. The ETA and its lateness never break across lines.
 */
export function CurrentRoom({ room, now, idle }: Props) {
    if (!room) {
        return <span className="text-sm text-muted-foreground">{idle}</span>;
    }

    const progress = timeUsed(room.startedAt, room.etaAt, now);

    return (
        <>
            <RoomPlate number={room.number} />
            <span className="min-w-0 flex-1 text-sm">
                <span className="font-semibold">Cleaning</span>
                <span className="block text-muted-foreground">
                    {room.startedAt &&
                        `started ${formatAgo(room.startedAt, now)} · `}
                    <span className="whitespace-nowrap">
                        {room.etaAt
                            ? `ETA ${formatEta(room.etaAt, now)}`
                            : 'no ETA yet'}
                    </span>
                </span>
                {progress !== null && (
                    <span
                        role="img"
                        aria-label={
                            progress.late
                                ? 'Past the ETA'
                                : `${Math.round(progress.share * 100)}% of the ETA used`
                        }
                        className="mt-1.5 block h-1.5 max-w-56 overflow-hidden rounded-full bg-muted"
                    >
                        <span
                            className={cn(
                                'block h-full rounded-full transition-[width] duration-700 ease-out',
                                progress.late
                                    ? 'bg-hms-urgent'
                                    : 'bg-hms-brass',
                            )}
                            style={{
                                width: `${Math.round(progress.share * 100)}%`,
                            }}
                        />
                    </span>
                )}
            </span>
        </>
    );
}

/** How much of the promised time is used, from 0 to 1; null without a start and an ETA. */
function timeUsed(
    startedAt: string | null,
    etaAt: string | null,
    now: Date,
): { share: number; late: boolean } | null {
    if (!startedAt || !etaAt) {
        return null;
    }

    const start = new Date(startedAt).getTime();
    const total = new Date(etaAt).getTime() - start;

    if (total <= 0) {
        return null;
    }

    const used = (now.getTime() - start) / total;

    return { share: Math.min(1, Math.max(0.03, used)), late: used > 1 };
}
