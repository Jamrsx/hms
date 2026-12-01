import type { CSSProperties } from 'react';
import { ROOM_STATUS_META } from '@/lib/hms';
import { cn } from '@/lib/utils';
import type { RoomStatus } from '@/types/hms';

type Props = {
    status: RoomStatus;
    urgent?: boolean;
    /** Hung in a dark rack cubby: larger, with the key-out label lightened for the walnut ground. */
    onRack?: boolean;
    className?: string;
};

/**
 * A key fob carrying a room's state. The text label always renders, and each
 * state also has its own edge, so the state never depends on colour alone.
 */
export function StatusFob({
    status,
    urgent = false,
    onRack = false,
    className,
}: Props) {
    const meta = ROOM_STATUS_META[status];
    const keyOut = status === 'occupied';
    const style: CSSProperties = { '--fob-tone': meta.tone } as CSSProperties;

    return (
        <span
            className={cn('inline-flex items-center gap-1.5', className)}
            data-status={status}
        >
            <span
                style={style}
                className={cn(
                    'inline-flex min-w-16 items-center justify-center rounded-t-md rounded-b-2xl px-2.5 text-[11px] leading-none font-bold tracking-[0.05em] whitespace-nowrap uppercase',
                    onRack ? 'h-9 min-w-[4.5rem]' : 'h-7',
                    keyOut
                        ? cn(
                              'border-2 border-dashed border-(--fob-tone) bg-transparent',
                              onRack
                                  ? 'text-hms-shell-muted'
                                  : 'text-muted-foreground',
                          )
                        : 'bg-(--fob-tone) text-white',
                    status === 'cleaning' && 'text-hms-walnut',
                    meta.edge === 'dotted' &&
                        'outline-2 outline-offset-2 outline-(--fob-tone) outline-dotted',
                    meta.edge === 'double' &&
                        'outline-[3px] outline-offset-1 outline-(--fob-tone) outline-double',
                    meta.edge === 'hatched' && 'hms-hatched',
                )}
            >
                {meta.label}
            </span>
            {urgent && (
                <span className="inline-flex h-5 items-center rounded-sm bg-hms-urgent px-1.5 text-[10px] leading-none font-bold tracking-[0.06em] text-white uppercase">
                    Urgent
                </span>
            )}
        </span>
    );
}
