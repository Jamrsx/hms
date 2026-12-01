import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { AddRoomDialog } from '@/components/hms/add-room-dialog';
import { ASSIGNABLE_STATUSES, KeyRack } from '@/components/hms/key-rack';
import { AssignDialog, RoomPanel } from '@/components/hms/room-panel';
import { Button } from '@/components/ui/button';
import { BOARD_PROPS, ROOM_STATUS_META } from '@/lib/hms';
import { fieldClass } from '@/lib/styles';
import { cn } from '@/lib/utils';
import { index as roomsIndex } from '@/routes/rooms';
import type {
    BoardFloor,
    HousekeeperOption,
    RoomCard,
    RoomDetail,
    RoomStatus,
} from '@/types/hms';

type Filters = {
    floor: string;
    category: string;
    status: RoomStatus | '';
    mine: boolean;
};

type Option = { id: number; name: string };

type Props = {
    floors: BoardFloor[];
    counts: Record<RoomStatus, number>;
    urgentCount: number;
    filters: Filters;
    options: { floors: Option[]; categories: Option[] };
    assignableHousekeepers: HousekeeperOption[];
    selectedRoom?: RoomDetail | null;
};

const FRONT_OFFICE_ORDER: RoomStatus[] = [
    'ready',
    'occupied',
    'dirty',
    'assigned',
    'cleaning',
    'inspection',
    'out_of_order',
];

/* Supervisors work the dirty and unassigned rooms first. */
const SUPERVISOR_ORDER: RoomStatus[] = [
    'dirty',
    'assigned',
    'cleaning',
    'inspection',
    'ready',
    'occupied',
    'out_of_order',
];

function roomFromUrl(): number | null {
    const value = new URLSearchParams(window.location.search).get('room');
    const id = value ? Number(value) : NaN;

    return Number.isInteger(id) && id > 0 ? id : null;
}

/** The board URL for the given filters, with the room panel open or closed. */
function boardUrl(filters: Filters, room: number | null): string {
    return roomsIndex.url({
        query: {
            floor: filters.floor || undefined,
            category: filters.category || undefined,
            status: filters.status || undefined,
            mine: filters.mine ? 1 : undefined,
            room: room ?? undefined,
        },
    });
}

export default function RoomsIndex({
    floors,
    counts,
    urgentCount,
    filters,
    options,
    assignableHousekeepers,
    selectedRoom,
}: Props) {
    const { auth, errors } = usePage().props as {
        auth: { user: { role?: string } };
        errors: Record<string, string | undefined>;
    };
    const isSupervisor = auth.user.role === 'supervisor';
    const isFrontOffice = auth.user.role === 'front_office';
    const [panelRoomId, setPanelRoomId] = useState<number | null>(roomFromUrl);
    const [selecting, setSelecting] = useState(false);
    const [selected, setSelected] = useState<Map<number, RoomCard>>(new Map());
    const [assignOpen, setAssignOpen] = useState(false);
    // The rooms as the supervisor saw them when opening "Assign selected".
    const [assignRooms, setAssignRooms] = useState<RoomCard[]>([]);
    const [panelDialogOpen, setPanelDialogOpen] = useState(false);
    const [addOpen, setAddOpen] = useState(false);
    const dialogOpen = assignOpen || panelDialogOpen || addOpen;
    const [now, setNow] = useState(() => new Date());

    const { stop, start } = usePoll(7000, { only: [...BOARD_PROPS] });

    // Never refresh the board under an open dialog: it acts on what the user saw.
    useEffect(() => {
        if (dialogOpen) {
            stop();
        } else {
            start();
        }
    }, [dialogOpen, stop, start]);

    // Relative times ("12 min ago", "5 min late") move on between polls.
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [floors]);

    // A deep link (?room=ID) opens the panel: fetch its detail once.
    useEffect(() => {
        if (panelRoomId !== null && selectedRoom === undefined) {
            router.reload({ only: ['selectedRoom'] });
        }
        // Only on first render; later openings go through openRoom().
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    /*
     * Selections keep the card as it was tapped, so "Assign selected" sends the
     * status the supervisor saw. Rooms that can no longer be assigned drop out.
     */
    const live = useMemo(
        () =>
            new Map(
                floors.flatMap((floor) => floor.rooms).map((r) => [r.id, r]),
            ),
        [floors],
    );
    const selectedRooms = [...selected.values()].filter((room) => {
        const card = live.get(room.id);

        return card !== undefined && ASSIGNABLE_STATUSES.includes(card.status);
    });

    const visit = (url: string) =>
        router.get(
            url,
            {},
            {
                only: ['selectedRoom'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );

    const openRoom = (room: RoomCard) => {
        setPanelRoomId(room.id);
        visit(boardUrl(filters, room.id));
    };

    const closeRoom = () => {
        setPanelRoomId(null);
        setPanelDialogOpen(false);
        visit(boardUrl(filters, null));
    };

    const filter = (change: Partial<Filters>) => {
        setSelected(new Map());
        router.get(
            boardUrl({ ...filters, ...change }, null),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const toggle = (room: RoomCard) =>
        setSelected((current) => {
            const next = new Map(current);

            if (next.has(room.id)) {
                next.delete(room.id);
            } else {
                next.set(room.id, room);
            }

            return next;
        });

    const selectMany = (rooms: RoomCard[]) =>
        setSelected((current) => {
            const next = new Map(current);
            rooms.forEach((room) => next.set(room.id, room));

            return next;
        });

    const total = FRONT_OFFICE_ORDER.reduce(
        (sum, status) => sum + counts[status],
        0,
    );
    const filtered =
        filters.floor !== '' ||
        filters.category !== '' ||
        filters.status !== '' ||
        filters.mine;
    const order = isSupervisor ? SUPERVISOR_ORDER : FRONT_OFFICE_ORDER;

    return (
        <>
            <Head title="Rooms" />
            <div className="mx-auto w-full max-w-[1600px] px-4 pt-5 pb-28 md:px-7">
                <div className="mb-4 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                    <div>
                        <h1 className="text-xl font-semibold">Rooms</h1>
                        <p className="text-sm text-muted-foreground">
                            {isSupervisor
                                ? `${counts.dirty} dirty and unassigned · ${counts.inspection} waiting inspection`
                                : `${counts.ready} of ${total} ready · ${counts.cleaning + counts.assigned + counts.dirty} being prepared`}
                            {urgentCount > 0 && (
                                <>
                                    {' · '}
                                    <span className="font-semibold text-hms-urgent">
                                        {urgentCount} urgent
                                    </span>
                                </>
                            )}
                        </p>
                    </div>
                    {isFrontOffice && (
                        <Button
                            className="h-11 px-4"
                            onClick={() => setAddOpen(true)}
                        >
                            Add room
                        </Button>
                    )}
                    {isSupervisor && (
                        <Button
                            variant={selecting ? 'default' : 'outline'}
                            className="h-11 px-4"
                            aria-pressed={selecting}
                            onClick={() => {
                                setSelecting((value) => !value);
                                setSelected(new Map());
                            }}
                        >
                            {selecting
                                ? 'Done selecting'
                                : 'Select rooms to assign'}
                        </Button>
                    )}
                </div>

                <div className="mb-4 flex flex-wrap items-center gap-2">
                    {/* On a phone the chips scroll sideways past the screen edge; from sm up they share the selects' rows. */}
                    <div
                        className="-mx-4 flex w-[calc(100%+2rem)] scroll-px-4 [scrollbar-width:thin] gap-2 overflow-x-auto px-4 py-1 sm:contents"
                        role="group"
                        aria-label="Filter by state"
                    >
                        <button
                            type="button"
                            aria-pressed={filters.status === ''}
                            onClick={() => filter({ status: '' })}
                            className={chipClass(filters.status === '')}
                        >
                            All
                            <span className="tabular-nums">{total}</span>
                        </button>
                        {order.map((status) => (
                            <button
                                key={status}
                                type="button"
                                aria-pressed={filters.status === status}
                                onClick={() =>
                                    filter({
                                        status:
                                            filters.status === status
                                                ? ''
                                                : status,
                                    })
                                }
                                className={chipClass(filters.status === status)}
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'size-2.5 rounded-full',
                                        status === 'occupied' &&
                                            'border-[1.5px] border-dashed border-current',
                                    )}
                                    style={
                                        status === 'occupied'
                                            ? undefined
                                            : {
                                                  backgroundColor:
                                                      ROOM_STATUS_META[status]
                                                          .tone,
                                              }
                                    }
                                />
                                {ROOM_STATUS_META[status].label}
                                <span className="tabular-nums">
                                    {counts[status]}
                                </span>
                            </button>
                        ))}
                    </div>

                    <label className="sr-only" htmlFor="filter-floor">
                        Floor
                    </label>
                    <select
                        id="filter-floor"
                        value={filters.floor}
                        onChange={(event) =>
                            filter({ floor: event.target.value })
                        }
                        className={fieldClass}
                    >
                        <option value="">All floors</option>
                        {options.floors.map((floor) => (
                            <option key={floor.id} value={floor.id}>
                                {floor.name}
                            </option>
                        ))}
                    </select>
                    <label className="sr-only" htmlFor="filter-category">
                        Category
                    </label>
                    <select
                        id="filter-category"
                        value={filters.category}
                        onChange={(event) =>
                            filter({ category: event.target.value })
                        }
                        className={fieldClass}
                    >
                        <option value="">All categories</option>
                        {options.categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    {isSupervisor && (
                        <label className="flex min-h-11 items-center gap-2 px-1 text-sm">
                            <input
                                type="checkbox"
                                checked={filters.mine}
                                onChange={(event) =>
                                    filter({ mine: event.target.checked })
                                }
                                className="hms-choice"
                            />
                            My team's rooms only
                        </label>
                    )}
                    {filtered && (
                        <Button
                            variant="ghost"
                            className="h-11"
                            onClick={() =>
                                filter({
                                    floor: '',
                                    category: '',
                                    status: '',
                                    mine: false,
                                })
                            }
                        >
                            Clear filters
                        </Button>
                    )}
                </div>

                {errors.room && panelRoomId === null && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.room}
                    </p>
                )}

                {floors.length > 0 ? (
                    <KeyRack
                        floors={floors}
                        now={now}
                        selecting={selecting}
                        selectedIds={
                            new Set(selectedRooms.map((room) => room.id))
                        }
                        onOpen={openRoom}
                        onToggle={toggle}
                        onSelectMany={selectMany}
                    />
                ) : (
                    <div className="rounded-[10px] border border-dashed bg-card px-6 py-12 text-center">
                        {filtered ? (
                            <p className="text-sm">
                                No rooms match these filters.
                            </p>
                        ) : (
                            <p className="text-sm">
                                No rooms yet.
                                {isFrontOffice && (
                                    <>
                                        {' '}
                                        <button
                                            type="button"
                                            className="min-h-11 font-medium underline"
                                            onClick={() => setAddOpen(true)}
                                        >
                                            Add the first room
                                        </button>
                                        .
                                    </>
                                )}
                            </p>
                        )}
                    </div>
                )}
            </div>

            {selecting && (
                <div className="fixed inset-x-0 bottom-0 z-40 border-t border-hms-walnut bg-hms-walnut text-hms-shell-ink hms-on-walnut">
                    <div className="mx-auto flex w-full max-w-[1600px] flex-wrap items-center justify-between gap-3 px-4 py-3 md:px-7">
                        <p className="text-sm" aria-live="polite">
                            {selectedRooms.length === 0
                                ? 'Tap dirty, assigned or occupied rooms to select them.'
                                : `${selectedRooms.length} selected: ${selectedRooms.map((room) => room.number).join(', ')}`}
                        </p>
                        <div className="flex gap-2">
                            {selectedRooms.length > 0 && (
                                <Button
                                    variant="ghost"
                                    className="h-11 text-hms-shell-ink hover:bg-hms-walnut-soft hover:text-white"
                                    onClick={() => setSelected(new Map())}
                                >
                                    Clear
                                </Button>
                            )}
                            <Button
                                className="h-11 bg-hms-brass px-5 text-hms-plate-ink hover:bg-hms-brass/90 focus-visible:outline-hms-shell-ink"
                                disabled={selectedRooms.length === 0}
                                onClick={() => {
                                    setAssignRooms(selectedRooms);
                                    setAssignOpen(true);
                                }}
                            >
                                Assign selected
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {isFrontOffice && (
                <AddRoomDialog
                    open={addOpen}
                    onOpenChange={setAddOpen}
                    options={options}
                />
            )}

            <AssignDialog
                open={assignOpen}
                onOpenChange={setAssignOpen}
                rooms={assignRooms}
                housekeepers={assignableHousekeepers}
                onAssigned={() => {
                    setSelected(new Map());
                    setSelecting(false);
                }}
            />

            <RoomPanel
                roomId={panelRoomId}
                room={selectedRoom}
                housekeepers={assignableHousekeepers}
                options={options}
                now={now}
                onClose={closeRoom}
                onDialogChange={setPanelDialogOpen}
            />
        </>
    );
}

function chipClass(active: boolean): string {
    return cn(
        'inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-md border px-3 text-sm font-medium whitespace-nowrap transition-colors',
        // Two and a half chips fill a phone, so the third is always visibly cut off.
        'max-sm:min-w-[calc((100vw-1rem)/2.5-0.5rem)]',
        active
            ? 'border-hms-walnut bg-hms-walnut text-primary-foreground'
            : 'border-input bg-card hover:bg-accent',
    );
}
