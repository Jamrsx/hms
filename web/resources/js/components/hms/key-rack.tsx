import { RoomCubby } from '@/components/hms/room-cubby';
import type { BoardFloor, RoomCard, RoomStatus } from '@/types/hms';

/** States a room can be assigned from: checkout work, or a stay-over clean. */
export const ASSIGNABLE_STATUSES: RoomStatus[] = [
    'dirty',
    'assigned',
    'occupied',
];

type Props = {
    floors: BoardFloor[];
    now: Date;
    selecting: boolean;
    selectedIds: Set<number>;
    onOpen: (room: RoomCard) => void;
    onToggle: (room: RoomCard) => void;
    onSelectMany: (rooms: RoomCard[]) => void;
};

/**
 * The key rack behind the counter: one row of fixed-size cubbies per floor,
 * top floor first. On a desktop it is as wide as its widest floor; below that
 * each floor is centred as a group of fixed columns under its name.
 */
export function KeyRack({
    floors,
    now,
    selecting,
    selectedIds,
    onOpen,
    onToggle,
    onSelectMany,
}: Props) {
    return (
        <div
            className="flex flex-col gap-4 rounded-[10px] bg-hms-walnut-soft p-3 hms-on-walnut sm:p-4 lg:w-fit lg:max-w-full"
            data-test="key-rack"
        >
            {floors.map((floor) => {
                const dirty = floor.rooms.filter(
                    (room) => room.status === 'dirty',
                );

                return (
                    <section
                        key={floor.id}
                        aria-label={floor.name}
                        className="grid grid-cols-[repeat(auto-fill,7.5rem)] justify-center gap-2 lg:flex lg:gap-3"
                    >
                        <div className="col-span-full flex items-center justify-between gap-3 lg:w-24 lg:shrink-0 lg:flex-col lg:items-start lg:justify-center">
                            <h2 className="text-[13px] font-bold tracking-[0.06em] text-hms-rack-label uppercase">
                                {floor.name}
                            </h2>
                            {selecting && dirty.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => onSelectMany(dirty)}
                                    className="min-h-11 rounded-md px-2 text-left text-xs font-semibold text-hms-shell-ink underline decoration-hms-brass underline-offset-4 hover:text-white lg:-ml-2"
                                >
                                    Select {dirty.length} dirty
                                </button>
                            )}
                        </div>
                        <ul className="col-span-full grid grid-cols-subgrid gap-2 lg:flex lg:flex-wrap">
                            {floor.rooms.map((room) => (
                                <li key={room.id}>
                                    <RoomCubby
                                        room={room}
                                        now={now}
                                        selecting={selecting}
                                        selectable={ASSIGNABLE_STATUSES.includes(
                                            room.status,
                                        )}
                                        selected={selectedIds.has(room.id)}
                                        onOpen={onOpen}
                                        onToggle={onToggle}
                                    />
                                </li>
                            ))}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}
