import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatDateTime, ROOM_STATUS_META } from '@/lib/hms';
import { fieldClass } from '@/lib/styles';
import { cn } from '@/lib/utils';
import {
    exportMethod as exportUrl,
    index as recordsIndex,
} from '@/routes/records';
import type { RoomStatus } from '@/types/hms';

type RecordRow = {
    id: number;
    at: string;
    roomNumber: string | null;
    actor: string;
    onBehalfOf: string | null;
    subject: string | null;
    event: string;
    from: string | null;
    to: string | null;
    fromKey: RoomStatus | null;
    toKey: RoomStatus | null;
    note: string | null;
};

type Records = {
    data: RecordRow[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Filters = {
    room: string;
    user: string;
    from: string;
    to: string;
    event: string;
};

type Props = {
    records: Records;
    filters: Filters;
    filterErrors: Partial<Record<keyof Filters, string>>;
    options: {
        rooms: { id: number; number: string }[];
        users: { id: number; name: string; active: boolean }[];
        events: { value: string; label: string }[];
    };
};

const pageLinkClass = buttonVariants({ variant: 'outline' });

function StatusMark({ status, label }: { status: RoomStatus; label: string }) {
    const meta = ROOM_STATUS_META[status];

    return (
        <span className="inline-flex items-center gap-1.5 whitespace-nowrap">
            <span
                aria-hidden="true"
                className={cn(
                    'size-2.5 shrink-0 rounded-full',
                    status === 'occupied' &&
                        'border-[1.5px] border-dashed border-current',
                )}
                style={
                    status === 'occupied'
                        ? undefined
                        : { backgroundColor: meta.tone }
                }
            />
            {label}
        </span>
    );
}

export default function RecordsIndex({
    records,
    filters,
    filterErrors,
    options,
}: Props) {
    const [values, setValues] = useState<Filters>(filters);
    const [seen, setSeen] = useState(filters);

    // Follow the server when it sends different filters (back/forward, a pagination link, clearing).
    if (seen !== filters) {
        setSeen(filters);
        setValues(filters);
    }

    const filtered = Object.values(values).some((value) => value !== '');
    const errorList = Object.values(filterErrors);

    const apply = (next: Filters) => {
        setValues(next);

        const query = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(
            recordsIndex.url({ query }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const change = (key: keyof Filters) => (value: string) =>
        apply({ ...values, [key]: value });

    return (
        <>
            <Head title="Records" />
            <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
                <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">Records</h1>
                        <p className="text-sm text-muted-foreground">
                            Every change to a room or a shift, newest first.
                            This log cannot be edited.
                        </p>
                    </div>
                    {/* A plain link: the browser downloads the file with the filters on screen. */}
                    <a
                        href={exportUrl.url({
                            query: Object.fromEntries(
                                Object.entries(filters).filter(
                                    ([, value]) => value !== '',
                                ),
                            ),
                        })}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Download for Excel
                    </a>
                </div>

                <form
                    role="search"
                    aria-label="Filter records"
                    onSubmit={(event) => event.preventDefault()}
                    className="mb-4 flex flex-wrap items-end gap-x-3 gap-y-3"
                >
                    <div className="flex max-w-full flex-col gap-1">
                        <label htmlFor="records-room" className="text-sm">
                            Room
                        </label>
                        <select
                            id="records-room"
                            value={values.room}
                            aria-invalid={filterErrors.room ? true : undefined}
                            onChange={(event) =>
                                change('room')(event.target.value)
                            }
                            className={fieldClass}
                        >
                            <option value="">All rooms</option>
                            {options.rooms.map((room) => (
                                <option key={room.id} value={room.id}>
                                    {room.number}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="flex max-w-full flex-col gap-1">
                        <label htmlFor="records-user" className="text-sm">
                            Person
                        </label>
                        <select
                            id="records-user"
                            value={values.user}
                            aria-invalid={filterErrors.user ? true : undefined}
                            onChange={(event) =>
                                change('user')(event.target.value)
                            }
                            className={fieldClass}
                        >
                            <option value="">Anyone</option>
                            {options.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                    {!user.active && ' (inactive)'}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="flex max-w-full flex-col gap-1">
                        <label htmlFor="records-event" className="text-sm">
                            Event
                        </label>
                        <select
                            id="records-event"
                            value={values.event}
                            aria-invalid={filterErrors.event ? true : undefined}
                            onChange={(event) =>
                                change('event')(event.target.value)
                            }
                            className={fieldClass}
                        >
                            <option value="">All events</option>
                            {options.events.map((event) => (
                                <option key={event.value} value={event.value}>
                                    {event.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="flex max-w-full flex-col gap-1">
                        <label htmlFor="records-from" className="text-sm">
                            From
                        </label>
                        <input
                            id="records-from"
                            type="date"
                            value={values.from}
                            aria-invalid={filterErrors.from ? true : undefined}
                            onChange={(event) =>
                                change('from')(event.target.value)
                            }
                            className={fieldClass}
                        />
                    </div>
                    <div className="flex max-w-full flex-col gap-1">
                        <label htmlFor="records-to" className="text-sm">
                            To
                        </label>
                        <input
                            id="records-to"
                            type="date"
                            value={values.to}
                            aria-invalid={filterErrors.to ? true : undefined}
                            onChange={(event) =>
                                change('to')(event.target.value)
                            }
                            className={fieldClass}
                        />
                    </div>
                    {filtered && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="h-11"
                            onClick={() =>
                                apply({
                                    room: '',
                                    user: '',
                                    from: '',
                                    to: '',
                                    event: '',
                                })
                            }
                        >
                            Clear filters
                        </Button>
                    )}
                </form>

                {errorList.length > 0 && (
                    <div
                        role="alert"
                        className="mb-4 rounded-md border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                    >
                        <p className="font-medium">
                            Some filters were not applied:
                        </p>
                        <ul>
                            {errorList.map((message) => (
                                <li key={message}>{message}</li>
                            ))}
                        </ul>
                    </div>
                )}

                {records.data.length === 0 ? (
                    <p className="rounded-[10px] border border-dashed bg-card px-6 py-10 text-center text-sm">
                        {filtered
                            ? 'No records match these filters.'
                            : 'No status records yet.'}
                    </p>
                ) : (
                    <>
                        <p
                            className="mb-2 text-sm text-muted-foreground tabular-nums"
                            aria-live="polite"
                        >
                            {records.from}–{records.to} of {records.total}
                        </p>
                        <div className="overflow-x-auto rounded-[10px] border bg-card">
                            <table className="w-full min-w-[44rem] text-left text-sm">
                                <thead>
                                    <tr className="border-b bg-hms-brass-wash text-hms-brass-ink">
                                        <th className="px-3 py-2.5 font-semibold">
                                            When
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Room
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Event
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Change
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            By
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            About
                                        </th>
                                        <th className="px-3 py-2.5 font-semibold">
                                            Note
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {records.data.map((row) => (
                                        <tr key={row.id} className="align-top">
                                            <td className="px-3 py-3 whitespace-nowrap tabular-nums">
                                                <time dateTime={row.at}>
                                                    {formatDateTime(row.at)}
                                                </time>
                                            </td>
                                            <td className="px-3 py-3">
                                                {row.roomNumber ? (
                                                    <span className="inline-flex min-w-11 justify-center rounded-[3px] bg-hms-brass px-2 py-0.5 font-display text-base leading-tight font-extrabold text-hms-plate-ink tabular-nums">
                                                        {row.roomNumber}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        No room
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-3 font-medium">
                                                {row.event}
                                            </td>
                                            <td className="px-3 py-3">
                                                {row.fromKey &&
                                                row.toKey &&
                                                row.fromKey !== row.toKey ? (
                                                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                        <StatusMark
                                                            status={row.fromKey}
                                                            label={
                                                                row.from ?? ''
                                                            }
                                                        />
                                                        <span
                                                            aria-label="to"
                                                            className="text-muted-foreground"
                                                        >
                                                            to
                                                        </span>
                                                        <StatusMark
                                                            status={row.toKey}
                                                            label={row.to ?? ''}
                                                        />
                                                    </span>
                                                ) : row.toKey &&
                                                  !row.fromKey ? (
                                                    <StatusMark
                                                        status={row.toKey}
                                                        label={row.to ?? ''}
                                                    />
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        No change
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                {row.actor}
                                                {row.onBehalfOf && (
                                                    <span className="block text-muted-foreground">
                                                        on behalf of{' '}
                                                        {row.onBehalfOf}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                {row.subject ?? (
                                                    <span className="text-muted-foreground">
                                                        None
                                                    </span>
                                                )}
                                            </td>
                                            <td className="max-w-80 px-3 py-3 break-words">
                                                {row.note ?? (
                                                    <span className="text-muted-foreground">
                                                        None
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {records.last_page > 1 && (
                            <nav
                                className="mt-4 flex items-center justify-between gap-3"
                                aria-label="Pages"
                            >
                                {records.prev_page_url ? (
                                    <Link
                                        href={records.prev_page_url}
                                        className={pageLinkClass}
                                        prefetch
                                    >
                                        Newer
                                    </Link>
                                ) : (
                                    <span />
                                )}
                                <span className="text-sm text-muted-foreground tabular-nums">
                                    Page {records.current_page} of{' '}
                                    {records.last_page}
                                </span>
                                {records.next_page_url ? (
                                    <Link
                                        href={records.next_page_url}
                                        className={pageLinkClass}
                                        prefetch
                                    >
                                        Older
                                    </Link>
                                ) : (
                                    <span />
                                )}
                            </nav>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
