import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ImageOff } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { RoomPlate } from '@/components/hms/room-plate';
import { postAction, SendBackDialog } from '@/components/hms/room-panel';
import { StatusFob } from '@/components/hms/status-fob';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatAgo, formatClock } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { index as inspectionsIndex } from '@/routes/inspections';
import { index as roomsIndex } from '@/routes/rooms';
import { approve } from '@/routes/tasks';
import type { InspectionRoom, ReviewPhoto } from '@/types/hms';

type Props = {
    rooms: InspectionRoom[];
    all: boolean;
    canFilter: boolean;
};

/** One photo in the full-size viewer, with where it came from. */
type Shot = ReviewPhoto & {
    room: string;
    area: string;
    kind: 'Before' | 'After';
};

const POLLED = ['rooms'] as const;

const toggleClass = (active: boolean) =>
    cn(
        'inline-flex h-11 items-center rounded-md border px-4 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid',
        active
            ? 'border-hms-walnut bg-hms-walnut text-hms-shell-ink'
            : 'border-input bg-card hover:bg-accent',
    );

export default function InspectionsIndex({ rooms, all, canFilter }: Props) {
    const { errors } = usePage().props as {
        errors: Record<string, string | undefined>;
    };
    const [now, setNow] = useState(() => new Date());
    const [busy, setBusy] = useState<number | null>(null);
    // The room as the user saw it when opening the dialog.
    const [sendBack, setSendBack] = useState<InspectionRoom | null>(null);
    const [sendBackOpen, setSendBackOpen] = useState(false);
    const [viewer, setViewer] = useState<{
        shots: Shot[];
        index: number;
    } | null>(null);

    const { stop, start } = usePoll(7000, { only: [...POLLED] });

    // Never refresh under an open dialog or photo: it acts on what the user saw.
    useEffect(() => {
        if (sendBackOpen || viewer) {
            stop();
        } else {
            start();
        }
    }, [sendBackOpen, viewer, stop, start]);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => setNow(new Date()), [rooms]);

    // Opened from the dashboard's "Inspect room" button: go straight to that room.
    useEffect(() => {
        const target = window.location.hash
            ? document.querySelector(window.location.hash)
            : null;

        target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, []);

    const approveRoom = (room: InspectionRoom) =>
        postAction(
            approve.url(room.taskId),
            { expected_status: room.status },
            { reload: POLLED },
            (value) => setBusy(value ? room.id : null),
        );

    const show = (everything: boolean) =>
        router.get(
            inspectionsIndex.url({
                query: { all: everything ? 1 : undefined },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const openPhoto = (room: InspectionRoom, photoId: number) => {
        const shots: Shot[] = room.review.areas.flatMap((area) => [
            ...area.before.map((photo) => ({
                ...photo,
                room: room.number,
                area: area.area,
                kind: 'Before' as const,
            })),
            ...area.after.map((photo) => ({
                ...photo,
                room: room.number,
                area: area.area,
                kind: 'After' as const,
            })),
        ]);

        setViewer({
            shots,
            index: Math.max(
                0,
                shots.findIndex((shot) => shot.id === photoId),
            ),
        });
    };

    return (
        <>
            <Head title="Inspections" />
            <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <div className="mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                    <div>
                        <h1 className="text-xl font-semibold">Inspections</h1>
                        <p className="text-sm text-muted-foreground">
                            {rooms.length}{' '}
                            {rooms.length === 1 ? 'room' : 'rooms'} waiting
                            {canFilter && !all && ' from your team'} · Compare
                            the before and after photos, then approve or send
                            back.
                        </p>
                    </div>
                    {canFilter && (
                        <div
                            className="flex gap-2"
                            role="group"
                            aria-label="Whose rooms"
                        >
                            <button
                                type="button"
                                aria-pressed={!all}
                                onClick={() => show(false)}
                                className={toggleClass(!all)}
                            >
                                My team
                            </button>
                            <button
                                type="button"
                                aria-pressed={all}
                                onClick={() => show(true)}
                                className={toggleClass(all)}
                            >
                                All rooms
                            </button>
                        </div>
                    )}
                </div>

                {errors.room && !sendBackOpen && (
                    <p
                        role="alert"
                        className="mb-3 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.room}
                    </p>
                )}

                {rooms.length === 0 ? (
                    <div className="rounded-[10px] border border-dashed bg-card px-6 py-12 text-center">
                        <p className="font-semibold">All caught up</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {canFilter && !all
                                ? 'No rooms from your team are waiting for inspection.'
                                : 'No rooms are waiting for inspection.'}{' '}
                            New ones appear here by themselves.
                        </p>
                    </div>
                ) : (
                    <ul className="grid gap-4">
                        {rooms.map((room) => (
                            <ReviewCard
                                key={room.id}
                                busy={busy === room.id}
                                now={now}
                                room={room}
                                onApprove={() => approveRoom(room)}
                                onPhoto={(id) => openPhoto(room, id)}
                                onSendBack={() => {
                                    setSendBack(room);
                                    setSendBackOpen(true);
                                }}
                            />
                        ))}
                    </ul>
                )}
            </div>

            {sendBack && (
                <SendBackDialog
                    open={sendBackOpen}
                    onOpenChange={setSendBackOpen}
                    room={sendBack}
                    taskId={sendBack.taskId}
                    housekeeper={sendBack.housekeeper ?? 'the housekeeper'}
                    reload={POLLED}
                />
            )}

            <PhotoViewer
                viewer={viewer}
                onClose={() => setViewer(null)}
                onMove={(index) =>
                    setViewer((current) => current && { ...current, index })
                }
            />
        </>
    );
}

function ReviewCard({
    busy,
    now,
    room,
    onApprove,
    onPhoto,
    onSendBack,
}: {
    busy: boolean;
    now: Date;
    room: InspectionRoom;
    onApprove: () => void;
    onPhoto: (id: number) => void;
    onSendBack: () => void;
}) {
    const { review } = room;
    const hasPhotos = review.areas.length > 0;
    const missingAfter = review.areas.filter(
        (area) => area.before.length > 0 && area.after.length === 0,
    );

    return (
        <li
            id={`room-${room.id}`}
            className="scroll-mt-24 overflow-hidden rounded-[12px] border bg-card shadow-xs target:ring-2 target:ring-hms-brass"
        >
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b px-4 py-3 md:px-5">
                <RoomPlate number={room.number} />
                <StatusFob status={room.status} urgent={room.isUrgent} />
                {room.taskType === 'stay_over' && (
                    <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold">
                        Stay-over clean
                    </span>
                )}
                {review.sentBackBefore && (
                    <span className="rounded-full bg-hms-urgent/10 px-2.5 py-1 text-xs font-semibold text-hms-urgent">
                        Cleaned again after send-back
                    </span>
                )}
                <span className="min-w-48 flex-1 text-sm">
                    <span className="font-semibold">
                        {room.housekeeper ?? 'Housekeeper'}
                    </span>{' '}
                    finished
                    {review.finishedAt &&
                        ` ${formatAgo(review.finishedAt, now)}`}
                    <span className="block text-muted-foreground">
                        {room.category ?? 'No category'}
                        {room.hasOpenProblem && ' · open problem report'}
                    </span>
                </span>
                <div className="flex w-full flex-wrap gap-2 sm:w-auto">
                    <Link
                        href={roomsIndex({ query: { room: room.id } })}
                        className={buttonVariants({ variant: 'ghost' })}
                    >
                        Room details
                    </Link>
                    <Button
                        variant="outline"
                        className="h-11 px-4"
                        onClick={onSendBack}
                    >
                        Send back
                    </Button>
                    <Button
                        className="h-11 px-5"
                        disabled={busy}
                        onClick={onApprove}
                    >
                        {busy ? 'Approving…' : `Approve ${room.number}`}
                    </Button>
                </div>
            </div>

            <dl className="grid grid-cols-2 gap-px bg-border sm:grid-cols-4">
                <Stat label="Time spent">
                    {formatMinutes(review.workedMinutes)}
                </Stat>
                <Stat label="Started">
                    {review.startedAt
                        ? formatClock(new Date(review.startedAt))
                        : '–'}
                </Stat>
                <Stat label="Finished">
                    {review.finishedAt
                        ? formatClock(new Date(review.finishedAt))
                        : '–'}
                </Stat>
                <Stat label="Promised time">
                    {review.etaAt ? (
                        <span
                            className={cn(
                                review.lateMinutes > 0
                                    ? 'text-hms-urgent'
                                    : 'text-hms-ready',
                            )}
                        >
                            {formatClock(new Date(review.etaAt))} ·{' '}
                            {review.lateMinutes > 0
                                ? `${formatMinutes(review.lateMinutes)} late`
                                : 'on time'}
                        </span>
                    ) : (
                        '–'
                    )}
                </Stat>
            </dl>

            <div className="px-4 py-4 md:px-5">
                {!hasPhotos ? (
                    <p className="flex items-center gap-2 rounded-md bg-muted px-3 py-3 text-sm text-muted-foreground">
                        <ImageOff className="size-4" aria-hidden="true" />
                        No photos. This cleaning was entered on the website, not
                        in the app. Check the room in person.
                    </p>
                ) : (
                    <>
                        {missingAfter.length > 0 && (
                            <p className="mb-3 text-sm font-medium text-hms-urgent">
                                No after photo for{' '}
                                {missingAfter.map((a) => a.area).join(', ')}.
                            </p>
                        )}
                        <div className="grid gap-3 lg:grid-cols-2">
                            {review.areas.map((area) => (
                                <div
                                    key={area.area}
                                    className="rounded-[10px] border bg-background p-3"
                                >
                                    <p className="mb-2 text-sm font-semibold">
                                        {area.area}
                                    </p>
                                    <div className="grid grid-cols-2 gap-3">
                                        <PhotoColumn
                                            label="Before"
                                            photos={area.before}
                                            room={room.number}
                                            area={area.area}
                                            onPhoto={onPhoto}
                                        />
                                        <PhotoColumn
                                            label="After"
                                            photos={area.after}
                                            room={room.number}
                                            area={area.area}
                                            onPhoto={onPhoto}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </li>
    );
}

function Stat({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="bg-card px-4 py-3 md:px-5">
            <dt className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="mt-0.5 font-semibold tabular-nums">{children}</dd>
        </div>
    );
}

function PhotoColumn({
    label,
    photos,
    room,
    area,
    onPhoto,
}: {
    label: string;
    photos: ReviewPhoto[];
    room: string;
    area: string;
    onPhoto: (id: number) => void;
}) {
    return (
        <div>
            <p className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            {photos.length === 0 ? (
                <div className="flex aspect-[4/3] items-center justify-center rounded-md border border-dashed text-xs text-muted-foreground">
                    No photo
                </div>
            ) : (
                <div className="grid gap-2">
                    {photos.map((photo) => (
                        <button
                            key={photo.id}
                            type="button"
                            onClick={() => onPhoto(photo.id)}
                            className="group relative block overflow-hidden rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            aria-label={`Open ${label.toLowerCase()} photo of ${area}, room ${room}`}
                        >
                            <img
                                src={photo.url}
                                alt={`${label}: ${area}, room ${room}`}
                                loading="lazy"
                                className="aspect-[4/3] w-full object-cover transition-transform duration-200 group-hover:scale-[1.03]"
                            />
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/** Full-size photos, with arrow keys or buttons to move between them. */
function PhotoViewer({
    viewer,
    onClose,
    onMove,
}: {
    viewer: { shots: Shot[]; index: number } | null;
    onClose: () => void;
    onMove: (index: number) => void;
}) {
    const count = viewer?.shots.length ?? 0;
    const index = viewer?.index ?? 0;
    const shot = viewer?.shots[index];

    const move = useCallback(
        (step: number) => {
            if (count > 0) {
                onMove((index + step + count) % count);
            }
        },
        [count, index, onMove],
    );

    useEffect(() => {
        if (!viewer) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'ArrowRight') {
                move(1);
            } else if (event.key === 'ArrowLeft') {
                move(-1);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [viewer, move]);

    return (
        <Dialog
            open={viewer !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent className="max-w-[min(1100px,95vw)] gap-3 p-4 sm:max-w-[min(1100px,95vw)]">
                {shot && (
                    <>
                        <DialogTitle>
                            Room {shot.room} · {shot.area} · {shot.kind}
                        </DialogTitle>
                        <DialogDescription>
                            Photo {index + 1} of {count}. Use the arrow keys to
                            move between photos.
                        </DialogDescription>
                        <img
                            src={shot.url}
                            alt={`${shot.kind}: ${shot.area}, room ${shot.room}`}
                            className="max-h-[72vh] w-full rounded-md bg-black object-contain"
                        />
                        {count > 1 && (
                            <div className="flex justify-between gap-2">
                                <Button
                                    variant="outline"
                                    onClick={() => move(-1)}
                                >
                                    <ChevronLeft aria-hidden="true" /> Previous
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => move(1)}
                                >
                                    Next <ChevronRight aria-hidden="true" />
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function formatMinutes(minutes: number): string {
    if (minutes < 60) {
        return `${minutes} min`;
    }

    return `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
}

InspectionsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Inspections',
            href: inspectionsIndex(),
        },
    ],
};
