import { Check, TriangleAlert } from 'lucide-react';
import { StatusFob } from '@/components/hms/status-fob';
import { etaParts, formatAgo, ROOM_STATUS_META } from '@/lib/hms';
import { cn } from '@/lib/utils';
import type { RoomCard } from '@/types/hms';

type Props = {
    room: RoomCard;
    now: Date;
    /** Supervisor multi-select: the cubby toggles selection instead of opening the panel. */
    selecting?: boolean;
    selectable?: boolean;
    selected?: boolean;
    onOpen: (room: RoomCard) => void;
    onToggle?: (room: RoomCard) => void;
};

const firstName = (name: string) => name.split(' ')[0];

/**
 * One proof line. Only `name` may be cut short; `before` and `after` always show whole.
 * `spoken`, on the first line, replaces both lines in the aria-label when they need more words.
 */
export type ProofLine = {
    before?: string;
    name?: string;
    after?: string;
    spoken?: string;
};

export const proofText = ({ before = '', name = '', after = '' }: ProofLine) =>
    `${before}${name}${after}`;

/** What a screen reader hears for the two proof lines. */
export const proofDescription = ([first, second]: [ProofLine, ProofLine]) =>
    first.spoken ?? [proofText(first), proofText(second)].join(', ');

/**
 * The two short proof lines under the fob: who and when, or the ETA and any
 * lateness while a room is being cleaned.
 */
export function proofLines(room: RoomCard, now: Date): [ProofLine, ProofLine] {
    const whoWhen: ProofLine = room.lastChange
        ? {
              name: firstName(room.lastChange.by),
              after: ` · ${formatAgo(room.lastChange.at, now)}`,
          }
        : { after: 'No changes yet' };
    const housekeeper = room.housekeeper ? firstName(room.housekeeper) : '';
    const eta = room.etaAt ? etaParts(room.etaAt, now) : null;
    const late: [ProofLine, ProofLine] | null = eta?.late
        ? [
              { after: `Late ${eta.time}` },
              housekeeper
                  ? { name: housekeeper, after: ` · ${eta.late}` }
                  : { after: eta.late },
          ]
        : null;

    switch (room.status) {
        case 'cleaning':
            return (
                late ?? [
                    { after: eta ? `Ready ${eta.time}` : 'Cleaning' },
                    housekeeper ? { name: housekeeper } : whoWhen,
                ]
            );
        case 'assigned':
            return [
                housekeeper
                    ? { before: 'For ', name: housekeeper }
                    : { after: 'Assigned' },
                whoWhen,
            ];
        case 'dirty':
            return [{ after: 'Unassigned' }, whoWhen];
        case 'inspection':
            return [
                housekeeper
                    ? { name: housekeeper, after: ' · done' }
                    : { after: 'Done' },
                room.lastChange
                    ? { after: formatAgo(room.lastChange.at, now) }
                    : whoWhen,
            ];
        case 'occupied': {
            // The guest is still in the room, so a late stay-over is a late clean, not a late checkout.
            if (eta?.late) {
                const due = `due ${eta.time}`;

                return [
                    {
                        after: 'Stay-over late',
                        spoken: ['Stay-over clean', housekeeper, due, eta.late]
                            .filter(Boolean)
                            .join(', '),
                    },
                    housekeeper
                        ? { name: housekeeper, after: ` · ${due}` }
                        : { after: due },
                ];
            }

            if (!housekeeper) {
                return [{ after: 'Key out' }, whoWhen];
            }

            const stayOver = { before: 'Stay-over · ', name: housekeeper };

            // The room stays Occupied, so a stay-over clean is "done", never "ready".
            return eta
                ? [{ after: `Done ${eta.time}` }, stayOver]
                : [stayOver, whoWhen];
        }
        default:
            return [{ name: room.category ?? 'No category' }, whoWhen];
    }
}

/** A proof line on one row: the name shortens first, so times and ages stay whole. */
export function ProofLineText({
    line,
    className,
}: {
    line: ProofLine;
    className?: string;
}) {
    return (
        <span className={cn('flex min-w-0 whitespace-pre', className)}>
            {line.before && <span className="shrink-0">{line.before}</span>}
            {line.name && <span className="truncate">{line.name}</span>}
            {line.after && <span className="shrink-0">{line.after}</span>}
        </span>
    );
}

/**
 * One cubby on the key rack. Every board draws it at the same fixed size.
 */
export function RoomCubby({
    room,
    now,
    selecting = false,
    selectable = false,
    selected = false,
    onOpen,
    onToggle,
}: Props) {
    const lines = proofLines(room, now);
    const [first, second] = lines;
    const label = ROOM_STATUS_META[room.status].label;
    const toggles = selecting && selectable;
    // Dims the contents, not the cubby, so an urgent band stays at full strength.
    const dimmed = selecting && !selectable;
    const description = [
        `Room ${room.number}`,
        label,
        room.isUrgent ? 'urgent request' : '',
        room.hasOpenProblem ? 'open problem report' : '',
        proofDescription(lines),
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <button
            type="button"
            role={toggles ? 'checkbox' : undefined}
            aria-checked={toggles ? selected : undefined}
            aria-label={description}
            disabled={dimmed}
            onClick={() => (toggles ? onToggle?.(room) : onOpen(room))}
            data-test="room-cubby"
            data-status={room.status}
            className={cn(
                'relative flex h-[8.75rem] w-[7.5rem] shrink-0 cursor-pointer flex-col items-center rounded-[4px] bg-hms-cubby pt-5 text-left shadow-[inset_0_2px_0_rgb(0_0_0/0.35)] transition-[background-color,box-shadow] duration-150 ease-out',
                'hover:bg-hms-cubby-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-hms-brass focus-visible:outline-solid',
                room.isUrgent &&
                    'shadow-[inset_0_2px_0_rgb(0_0_0/0.35),inset_0_0_0_2px_var(--hms-urgent)]',
                selected &&
                    'bg-hms-cubby-selected shadow-[inset_0_0_0_2px_var(--hms-brass)]',
                selected &&
                    room.isUrgent &&
                    'shadow-[inset_0_0_0_2px_var(--hms-brass),inset_0_0_0_5px_var(--hms-urgent)]',
                dimmed &&
                    'cursor-not-allowed bg-hms-cubby/45 hover:bg-hms-cubby/45 [&>:not([data-urgent])]:opacity-45',
            )}
        >
            {room.isUrgent && (
                <span
                    data-urgent
                    className={cn(
                        'absolute flex h-4 items-center justify-center bg-hms-urgent text-[11px] leading-none font-bold tracking-[0.08em] text-white uppercase',
                        // Inside the brass ring while selected, so both show.
                        selected
                            ? 'inset-x-0.5 top-0.5 rounded-t-[2px]'
                            : 'inset-x-0 top-0 rounded-t-[4px]',
                    )}
                >
                    Urgent
                </span>
            )}
            {room.hasOpenProblem && (
                <TriangleAlert
                    className="absolute top-[1.375rem] left-2 size-4 text-hms-problem-on-rack"
                    aria-hidden="true"
                />
            )}
            {toggles && (
                <span
                    aria-hidden="true"
                    className={cn(
                        'absolute top-[1.375rem] right-2 flex size-[18px] items-center justify-center rounded-[3px] border-2',
                        selected
                            ? 'border-hms-brass bg-hms-brass text-hms-plate-ink'
                            : 'border-hms-shell-muted/70',
                    )}
                >
                    {selected && <Check className="size-3" strokeWidth={3} />}
                </span>
            )}

            <span className="rounded-[3px] bg-hms-brass px-2.5 py-1 font-display text-xl leading-none font-extrabold text-hms-plate-ink tabular-nums">
                {room.number}
            </span>
            <span aria-hidden="true" className="h-2 w-0.5 bg-hms-hook" />
            <StatusFob status={room.status} onRack />

            <span className="absolute inset-x-1.5 bottom-2 flex flex-col items-center gap-0.5 text-center text-[11.5px] leading-tight text-hms-shell-muted">
                <ProofLineText
                    line={first}
                    className="max-w-full font-semibold text-hms-shell-ink"
                />
                <ProofLineText line={second} className="max-w-full" />
            </span>
        </button>
    );
}
