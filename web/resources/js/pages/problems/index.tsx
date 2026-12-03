import { Form, Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ProblemReportController from '@/actions/App/Http/Controllers/ProblemReportController';
import { Page } from '@/components/hms/page';
import { PageLinks, type Paginated } from '@/components/hms/page-links';
import { RoomPlate } from '@/components/hms/room-plate';
import { StatusFob } from '@/components/hms/status-fob';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime, ROOM_STATUS_META } from '@/lib/hms';
import {
    fieldClass,
    fileFieldClass,
    formCardClass,
    surfaceClass,
} from '@/lib/styles';
import { cn } from '@/lib/utils';
import type { RoomStatus } from '@/types/hms';

type Photo = { id: number; url: string; name: string };

type Report = {
    id: number;
    room: { id: number; number: string; status: RoomStatus };
    description: string;
    kind: string;
    kind_label: string;
    status: 'open' | 'resolved';
    reported_by: string;
    on_behalf_of: string | null;
    created_at: string;
    resolved_by: string | null;
    resolved_at: string | null;
    resolution_note: string | null;
    photos: Photo[];
    can_resolve: boolean;
    can_set_out_of_order: boolean;
};

type Filters = { status: string; room: string; mine: boolean; kind: string };
type KindOption = { value: string; label: string };
type RoomOption = { id: number; number: string; status: RoomStatus };
type HousekeeperOption = { id: number; name: string };

const formatTime = (value: string | null) =>
    value ? formatDateTime(value) : '';

export default function ProblemsIndex({
    reports,
    filters,
    rooms,
    housekeepers,
    kinds,
}: {
    reports: Paginated<Report>;
    filters: Filters;
    rooms: RoomOption[];
    housekeepers: HousekeeperOption[];
    kinds: KindOption[];
}) {
    const { auth, errors } = usePage().props;
    const isSupervisor = auth.user.role === 'supervisor';
    const [formKey, setFormKey] = useState(0);

    const filter = (change: Partial<Filters>) => {
        const next = { ...filters, ...change };

        router.get(
            ProblemReportController.index.url(),
            {
                status: next.status || undefined,
                room: next.room || undefined,
                mine: next.mine ? 1 : undefined,
                kind: next.kind || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Problems" />
            <Page title="Problems" description="Problem reports with photos">
                {errors.room && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.room}
                    </p>
                )}
                {errors.report && (
                    <p
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        {errors.report}
                    </p>
                )}

                <h2 className="mb-2 text-base font-semibold">
                    Report a problem
                </h2>
                <Form
                    key={formKey}
                    {...ProblemReportController.store.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setFormKey((key) => key + 1)}
                    className={cn(formCardClass, 'mb-8')}
                >
                    {({ processing, errors: formErrors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="room_id">Room</Label>
                                <select
                                    id="room_id"
                                    name="room_id"
                                    required
                                    defaultValue=""
                                    className={fieldClass}
                                >
                                    <option value="" disabled>
                                        Choose a room
                                    </option>
                                    {rooms.map((room) => (
                                        <option key={room.id} value={room.id}>
                                            {room.number} (
                                            {
                                                ROOM_STATUS_META[room.status]
                                                    .label
                                            }
                                            )
                                        </option>
                                    ))}
                                </select>
                                <InputError message={formErrors.room_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="kind">Type of problem</Label>
                                <select
                                    id="kind"
                                    name="kind"
                                    defaultValue="damaged"
                                    className={fieldClass}
                                >
                                    {kinds.map((kind) => (
                                        <option
                                            key={kind.value}
                                            value={kind.value}
                                        >
                                            {kind.label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid gap-2 md:col-span-2">
                                <Label htmlFor="description">
                                    What is the problem?
                                </Label>
                                <textarea
                                    id="description"
                                    name="description"
                                    required
                                    maxLength={1000}
                                    rows={3}
                                    className={fieldClass}
                                />
                                <InputError message={formErrors.description} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="photos">
                                    Photos (1 to 5, up to 8 MB each)
                                </Label>
                                <input
                                    id="photos"
                                    type="file"
                                    name="photos[]"
                                    accept="image/jpeg,image/png,image/webp,image/heic"
                                    multiple
                                    required
                                    className={fileFieldClass}
                                />
                                <InputError
                                    message={
                                        formErrors.photos ??
                                        Object.entries(formErrors).find(
                                            ([key]) =>
                                                key.startsWith('photos.'),
                                        )?.[1]
                                    }
                                />
                            </div>

                            {isSupervisor && housekeepers.length > 0 && (
                                <div className="grid gap-2">
                                    <Label htmlFor="on_behalf_of_id">
                                        Reported for (optional)
                                    </Label>
                                    <select
                                        id="on_behalf_of_id"
                                        name="on_behalf_of_id"
                                        defaultValue=""
                                        className={fieldClass}
                                    >
                                        <option value="">Myself</option>
                                        {housekeepers.map((housekeeper) => (
                                            <option
                                                key={housekeeper.id}
                                                value={housekeeper.id}
                                            >
                                                {housekeeper.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={formErrors.on_behalf_of_id}
                                    />
                                </div>
                            )}

                            <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm md:col-span-2">
                                <input
                                    type="checkbox"
                                    name="set_out_of_order"
                                    value="1"
                                    className="hms-choice"
                                />
                                Also set the room Out of order
                            </label>

                            <Button
                                type="submit"
                                className="justify-self-start"
                                disabled={processing}
                            >
                                Send problem report
                            </Button>
                        </>
                    )}
                </Form>

                <h2 className="mb-2 text-base font-semibold">Reports</h2>
                <div className="mb-4 flex flex-wrap items-center gap-4">
                    <div className="flex items-center gap-2">
                        <Label htmlFor="filter-status">Status</Label>
                        <select
                            id="filter-status"
                            value={filters.status}
                            onChange={(event) =>
                                filter({ status: event.target.value })
                            }
                            className={fieldClass}
                        >
                            <option value="">All</option>
                            <option value="open">Open</option>
                            <option value="resolved">Resolved</option>
                        </select>
                    </div>
                    <div className="flex items-center gap-2">
                        <Label htmlFor="filter-kind">Type</Label>
                        <select
                            id="filter-kind"
                            value={filters.kind}
                            onChange={(event) =>
                                filter({ kind: event.target.value })
                            }
                            className={fieldClass}
                        >
                            <option value="">All types</option>
                            {kinds.map((kind) => (
                                <option key={kind.value} value={kind.value}>
                                    {kind.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="flex items-center gap-2">
                        <Label htmlFor="filter-room">Room</Label>
                        <select
                            id="filter-room"
                            value={filters.room}
                            onChange={(event) =>
                                filter({ room: event.target.value })
                            }
                            className={fieldClass}
                        >
                            <option value="">All rooms</option>
                            {rooms.map((room) => (
                                <option key={room.id} value={room.id}>
                                    {room.number}
                                </option>
                            ))}
                        </select>
                    </div>
                    {isSupervisor && (
                        <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                            <input
                                type="checkbox"
                                checked={filters.mine}
                                onChange={(event) =>
                                    filter({ mine: event.target.checked })
                                }
                                className="hms-choice"
                            />
                            Reported by my team
                        </label>
                    )}
                </div>

                <ul className={cn(surfaceClass, 'divide-y')}>
                    {reports.data.map((report) => (
                        <li key={report.id} className="p-4">
                            <div className="mb-3 flex flex-wrap items-center gap-3">
                                <RoomPlate number={report.room.number} />
                                <StatusFob status={report.room.status} />
                                <span
                                    className={cn(
                                        'rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                        report.kind === 'missing'
                                            ? 'bg-hms-urgent/10 text-hms-urgent'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {report.kind_label}
                                </span>
                                <span className="text-sm font-semibold">
                                    {report.status === 'open'
                                        ? 'Report open'
                                        : 'Report resolved'}
                                </span>
                            </div>
                            <p className="mb-2 whitespace-pre-wrap">
                                {report.description}
                            </p>
                            <p className="mb-2 text-sm text-muted-foreground">
                                Reported by {report.reported_by}
                                {report.on_behalf_of &&
                                    ` for ${report.on_behalf_of}`}{' '}
                                on {formatTime(report.created_at)}
                            </p>
                            <div className="mb-2 flex flex-wrap gap-2">
                                {report.photos.map((photo) => (
                                    <a
                                        key={photo.id}
                                        href={photo.url}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <img
                                            src={photo.url}
                                            alt={`Photo of the problem in room ${report.room.number}: ${photo.name}`}
                                            className="h-20 w-20 rounded-md object-cover"
                                        />
                                    </a>
                                ))}
                            </div>

                            {report.status === 'resolved' && (
                                <p className="text-sm">
                                    Resolved by {report.resolved_by} on{' '}
                                    {formatTime(report.resolved_at)}
                                    {report.resolution_note &&
                                        `: ${report.resolution_note}`}
                                </p>
                            )}

                            {report.can_set_out_of_order && (
                                <Button
                                    variant="outline"
                                    onClick={() => {
                                        if (
                                            confirm(
                                                `Set room ${report.room.number} Out of order?`,
                                            )
                                        ) {
                                            router.post(
                                                ProblemReportController.outOfOrder.url(
                                                    report.id,
                                                ),
                                                {
                                                    expected_status:
                                                        report.room.status,
                                                },
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                >
                                    Set room Out of order
                                </Button>
                            )}

                            {report.can_resolve && (
                                <Form
                                    {...ProblemReportController.resolve.form(
                                        report.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="mt-2 flex flex-wrap items-end gap-2"
                                >
                                    {({ processing, errors: formErrors }) => (
                                        <>
                                            <div className="grid gap-1">
                                                <Label
                                                    htmlFor={`note-${report.id}`}
                                                >
                                                    Resolution note
                                                </Label>
                                                <Input
                                                    id={`note-${report.id}`}
                                                    name="note"
                                                    maxLength={1000}
                                                />
                                                <InputError
                                                    message={formErrors.note}
                                                />
                                            </div>
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                            >
                                                Mark resolved
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}
                        </li>
                    ))}
                    {reports.data.length === 0 && (
                        <li className="p-4 text-sm text-muted-foreground">
                            No problem reports to show.
                        </li>
                    )}
                </ul>

                <PageLinks pages={reports} />
            </Page>
        </>
    );
}
