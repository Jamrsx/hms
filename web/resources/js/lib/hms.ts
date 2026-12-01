import type { Role, RoomStatus, RoomStatusMeta } from '@/types/hms';

export const ROOM_STATUS_META: Record<RoomStatus, RoomStatusMeta> = {
    ready: { label: 'Ready', tone: 'var(--hms-ready)', edge: 'solid' },
    dirty: { label: 'Dirty', tone: 'var(--hms-dirty)', edge: 'solid' },
    assigned: { label: 'Assigned', tone: 'var(--hms-dirty)', edge: 'dotted' },
    cleaning: {
        label: 'Cleaning',
        tone: 'var(--hms-cleaning)',
        edge: 'dotted',
    },
    inspection: {
        label: 'Inspection',
        tone: 'var(--hms-inspection)',
        edge: 'double',
    },
    occupied: {
        label: 'Occupied',
        tone: 'var(--hms-occupied)',
        edge: 'dashed',
    },
    out_of_order: {
        label: 'Out of order',
        tone: 'var(--hms-ooo)',
        edge: 'hatched',
    },
};

export const ROLE_LABELS: Record<Role, string> = {
    front_office: 'Front Office',
    supervisor: 'Housekeeper Supervisor',
    housekeeper: 'Housekeeper',
};

/**
 * The browser tab title: "Log in - Harbor House". Inertia builds the tag from HTML and has already escaped
 * the page's part, so the hotel name is escaped here.
 */
export function pageTitle(title: string, hotelName: string = ''): string {
    const hotel = hotelName
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;');

    return [title, hotel].filter(Boolean).join(' - ');
}

/** The hotel's IANA time zone. Set once from the shared `hotel.timezone` prop; every time on screen uses it. */
let hotelTimeZone = 'Asia/Manila';

export function setHotelTimeZone(zone: string | undefined | null): void {
    if (zone) {
        hotelTimeZone = zone;
    }
}

const formatters = new Map<string, Intl.DateTimeFormat>();

function formatterFor(
    key: string,
    options: Intl.DateTimeFormatOptions,
    timeZone: string = hotelTimeZone,
): Intl.DateTimeFormat {
    const cacheKey = `${timeZone}|${key}`;
    let formatter = formatters.get(cacheKey);

    if (!formatter) {
        formatter = new Intl.DateTimeFormat('en-US', { ...options, timeZone });
        formatters.set(cacheKey, formatter);
    }

    return formatter;
}

const CLOCK = { hour: 'numeric', minute: '2-digit' } as const;
const SHORT_DATE = { month: 'short', day: 'numeric' } as const;

type Parts = {
    year: number;
    month: number;
    day: number;
    hour: number;
    minute: number;
    second: number;
};

/** Wall-clock parts of an instant in a time zone. */
function zonedParts(date: Date, timeZone: string = hotelTimeZone): Parts {
    const values: Record<string, number> = {};

    for (const part of formatterFor(
        'parts',
        {
            year: 'numeric',
            month: 'numeric',
            day: 'numeric',
            hour: 'numeric',
            minute: 'numeric',
            second: 'numeric',
            hourCycle: 'h23',
        },
        timeZone,
    ).formatToParts(date)) {
        values[part.type] = Number(part.value);
    }

    return values as Parts;
}

/** The instant at which the wall clock in a time zone reads the given date and time. */
function zonedTimeToDate(
    parts: Omit<Parts, 'second'>,
    timeZone: string = hotelTimeZone,
): Date {
    const wall = Date.UTC(
        parts.year,
        parts.month - 1,
        parts.day,
        parts.hour,
        parts.minute,
    );
    const offsetAt = (instant: number) => {
        const p = zonedParts(new Date(instant), timeZone);

        return (
            Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second) -
            Math.floor(instant / 1000) * 1000
        );
    };
    const first = wall - offsetAt(wall);

    return new Date(wall - offsetAt(first));
}

/** "2:14 PM" in hotel time. */
export function formatClock(date: Date): string {
    return formatterFor('clock', CLOCK).format(date);
}

/** "Nov 26" in hotel time. */
export function formatShortDate(date: Date): string {
    return formatterFor('shortDate', SHORT_DATE).format(date);
}

/** "Nov 26, 2026, 2:14 PM" in hotel time, for logs and request cards. */
export function formatDateTime(iso: string | Date): string {
    return formatterFor('dateTime', {
        ...SHORT_DATE,
        year: 'numeric',
        ...CLOCK,
    }).format(new Date(iso));
}

/** Weekday ("Thu") of a Y-m-d calendar day. A bare day has no time zone, so it is never shifted. */
export function formatWeekday(day: string): string {
    return formatterFor('weekday', { weekday: 'short' }, 'UTC').format(
        new Date(`${day}T12:00:00Z`),
    );
}

function isSameHotelDay(a: Date, b: Date): boolean {
    const x = zonedParts(a);
    const y = zonedParts(b);

    return x.year === y.year && x.month === y.month && x.day === y.day;
}

/**
 * The instant of "hh:mm" on the hotel's wall clock: today, or tomorrow when that time has already passed.
 * Reads what a person types the way the board shows it, whatever zone the browser is in.
 */
export function etaFromClock(value: string, now: Date): Date | null {
    const [hour, minute] = value.split(':').map(Number);

    if (Number.isNaN(hour) || Number.isNaN(minute)) {
        return null;
    }

    const today = zonedParts(now);
    const at = (dayOffset: number) => {
        const day = new Date(
            Date.UTC(today.year, today.month - 1, today.day + dayOffset),
        );

        return zonedTimeToDate({
            year: day.getUTCFullYear(),
            month: day.getUTCMonth() + 1,
            day: day.getUTCDate(),
            hour,
            minute,
        });
    };
    const eta = at(0);

    return eta.getTime() <= now.getTime() ? at(1) : eta;
}

function minutesLabel(minutes: number): string {
    if (minutes < 60) {
        return `${minutes} min`;
    }

    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}

/** An ETA's clock time ("~2:40 PM"), and how late it is ("5 min late") once it has passed. */
export function etaParts(
    iso: string,
    now: Date = new Date(),
): { time: string; minutes: number; late: string | null } {
    const eta = new Date(iso);
    const minutes = Math.round((eta.getTime() - now.getTime()) / 60000);

    return {
        time: `~${formatClock(eta)}`,
        minutes,
        late: minutes < 0 ? `${minutesLabel(-minutes)} late` : null,
    };
}

/**
 * Estimated completion time for a guest-facing answer:
 * "~2:40 PM · 25 min", "~2:40 PM · due now", "~2:40 PM · 5 min late".
 */
export function formatEta(iso: string, now: Date = new Date()): string {
    const { time, minutes, late } = etaParts(iso, now);

    return `${time} · ${late ?? (minutes === 0 ? 'due now' : minutesLabel(minutes))}`;
}

/** Relative time for proof lines: "just now", "12 min ago", "3 h ago". */
export function formatAgo(iso: string, now: Date = new Date()): string {
    const then = new Date(iso);
    const minutes = Math.max(
        0,
        Math.floor((now.getTime() - then.getTime()) / 60000),
    );

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${minutes} min ago`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours} h ago`;
    }

    return hours < 48 ? 'yesterday' : formatShortDate(then);
}

/** Props the rooms board refreshes on every poll and after every action. */
export const BOARD_PROPS = [
    'floors',
    'counts',
    'urgentCount',
    'selectedRoom',
] as const;

/** "2:14 PM" today, "Nov 26, 2:14 PM" on another day (hotel days). */
export function formatStamp(iso: string, now: Date = new Date()): string {
    const at = new Date(iso);

    return isSameHotelDay(at, now)
        ? formatClock(at)
        : formatterFor('dayClock', { ...SHORT_DATE, ...CLOCK }).format(at);
}
