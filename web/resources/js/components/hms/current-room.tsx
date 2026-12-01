import { RoomPlate } from '@/components/hms/room-plate';
import { formatAgo, formatEta } from '@/lib/hms';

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

/** The room a housekeeper is cleaning. The ETA and its lateness never break across lines. */
export function CurrentRoom({ room, now, idle }: Props) {
    if (!room) {
        return <span className="text-sm text-muted-foreground">{idle}</span>;
    }

    return (
        <>
            <RoomPlate number={room.number} />
            <span className="text-sm">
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
            </span>
        </>
    );
}
