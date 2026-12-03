import type { InertiaLinkProps } from '@inertiajs/react';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Menu } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { DutyStrip } from '@/components/hms/duty-strip';
import { NotificationBell } from '@/components/hms/notification-bell';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { UserMenuContent } from '@/components/user-menu-content';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { ROLE_LABELS } from '@/lib/hms';
import { cn, toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as attendanceIndex } from '@/routes/attendance';
import { index as housekeepingIndex } from '@/routes/housekeeping';
import { index as inspectionsIndex } from '@/routes/inspections';
import { index as locationsIndex } from '@/routes/locations';
import { index as problemsIndex } from '@/routes/problems';
import { index as recordsIndex } from '@/routes/records';
import { index as requestsIndex } from '@/routes/requests';
import { index as roomsIndex } from '@/routes/rooms';
import { index as setupDevices } from '@/routes/setup/devices';
import { edit as setupHotel } from '@/routes/setup/hotel';
import { index as setupRooms } from '@/routes/setup/rooms';
import { index as staffIndex } from '@/routes/staff';
import { index as teamIndex } from '@/routes/team';
import type { BreadcrumbItem, Role } from '@/types';

type Href = NonNullable<InertiaLinkProps['href']>;

type BadgeKey = 'inspections' | 'problems' | 'requests';

type NavLink = { title: string; href: Href; badge?: BadgeKey };

type NavGroup = { title: string; items: NavLink[] };

type NavEntry = NavLink | NavGroup;

function navFor(role: Role | undefined): NavEntry[] {
    if (role === 'supervisor') {
        return [
            { title: 'Team', href: teamIndex() },
            { title: 'Locations', href: locationsIndex() },
            { title: 'Rooms', href: roomsIndex() },
            {
                title: 'Inspections',
                href: inspectionsIndex(),
                badge: 'inspections',
            },
            { title: 'Problems', href: problemsIndex(), badge: 'problems' },
            { title: 'Requests', href: requestsIndex(), badge: 'requests' },
            { title: 'My housekeepers', href: staffIndex() },
            { title: 'Attendance', href: attendanceIndex() },
        ];
    }

    return [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Rooms', href: roomsIndex() },
        { title: 'Housekeeping', href: housekeepingIndex() },
        { title: 'Locations', href: locationsIndex() },
        {
            title: 'Inspections',
            href: inspectionsIndex(),
            badge: 'inspections',
        },
        { title: 'Problems', href: problemsIndex(), badge: 'problems' },
        { title: 'Requests', href: requestsIndex(), badge: 'requests' },
        { title: 'Records', href: recordsIndex() },
        {
            title: 'Setup',
            items: [
                { title: 'Floors & rooms', href: setupRooms() },
                { title: 'Staff', href: staffIndex() },
                { title: 'Attendance', href: attendanceIndex() },
                { title: 'Devices', href: setupDevices() },
                { title: 'Hotel', href: setupHotel() },
            ],
        },
    ];
}

const isGroup = (entry: NavEntry): entry is NavGroup => 'items' in entry;

/** Setup pages share one prefix; the group is active on any of them. */
const groupPrefixes = ['/setup', '/staff', '/attendance'];

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

export function AppHeader({ breadcrumbs = [] }: Props) {
    const { auth, hotel, badges } = usePage().props;
    const { currentUrl, isCurrentUrl } = useCurrentUrl();
    const getInitials = useInitials();
    const entries = navFor(auth.user.role);
    const roleLabel = auth.user.role ? ROLE_LABELS[auth.user.role] : '';

    const linkActive = (href: Href) => {
        const path = toUrl(href);

        return isCurrentUrl(href) || currentUrl.startsWith(`${path}/`);
    };

    const groupActive = (group: NavGroup) =>
        group.items.some((item) => linkActive(item.href)) ||
        groupPrefixes.some((prefix) => currentUrl.startsWith(prefix));

    return (
        <>
            <header className="bg-hms-walnut text-hms-shell-ink hms-on-walnut">
                <div className="mx-auto flex h-14 w-full max-w-[1600px] items-center gap-2 px-4 md:px-7">
                    <Sheet>
                        <SheetTrigger asChild>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="-ml-2 size-11 text-hms-shell-ink hover:bg-white/10 hover:text-white xl:hidden"
                                aria-label="Open navigation"
                            >
                                <Menu className="size-5" />
                            </Button>
                        </SheetTrigger>
                        <SheetContent
                            side="left"
                            className="w-72 gap-0 bg-hms-walnut p-0 text-hms-shell-ink hms-on-walnut"
                        >
                            <SheetHeader className="border-b border-white/10 px-5 py-4 text-left">
                                <SheetTitle className="text-base font-semibold text-hms-shell-ink">
                                    {hotel.name}
                                </SheetTitle>
                            </SheetHeader>
                            <nav
                                aria-label="Main"
                                className="flex flex-col gap-1 overflow-y-auto p-3"
                            >
                                {entries.map((entry) =>
                                    isGroup(entry) ? (
                                        <div
                                            key={entry.title}
                                            className="mt-3 flex flex-col gap-1"
                                        >
                                            <p className="px-3 pb-1 text-xs font-semibold tracking-[0.06em] text-hms-shell-muted uppercase">
                                                {entry.title}
                                            </p>
                                            {entry.items.map((item) => (
                                                <MobileLink
                                                    key={item.title}
                                                    item={item}
                                                    active={linkActive(
                                                        item.href,
                                                    )}
                                                />
                                            ))}
                                        </div>
                                    ) : (
                                        <MobileLink
                                            key={entry.title}
                                            item={entry}
                                            active={linkActive(entry.href)}
                                        />
                                    ),
                                )}
                            </nav>
                        </SheetContent>
                    </Sheet>

                    <Link
                        href={
                            auth.user.role === 'supervisor'
                                ? teamIndex()
                                : dashboard()
                        }
                        prefetch
                        className="mr-4 truncate text-[15px] font-bold text-hms-shell-ink"
                    >
                        {hotel.name}
                    </Link>

                    <nav
                        aria-label="Main"
                        className="hidden h-full items-stretch gap-1 xl:flex"
                    >
                        {entries.map((entry) =>
                            isGroup(entry) ? (
                                <DropdownMenu key={entry.title}>
                                    <DropdownMenuTrigger
                                        className={cn(
                                            navItemClass(groupActive(entry)),
                                            'cursor-pointer gap-1',
                                        )}
                                    >
                                        {entry.title}
                                        <ChevronDown
                                            className="size-3.5 opacity-80"
                                            aria-hidden="true"
                                        />
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="start"
                                        className="w-48"
                                    >
                                        {entry.items.map((item) => (
                                            <DropdownMenuItem
                                                key={item.title}
                                                asChild
                                            >
                                                <Link
                                                    href={item.href}
                                                    className={cn(
                                                        'w-full cursor-pointer',
                                                        linkActive(item.href) &&
                                                            'font-semibold',
                                                    )}
                                                    aria-current={
                                                        linkActive(item.href)
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                >
                                                    {item.title}
                                                </Link>
                                            </DropdownMenuItem>
                                        ))}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            ) : (
                                <Link
                                    key={entry.title}
                                    href={entry.href}
                                    className={navItemClass(
                                        linkActive(entry.href),
                                    )}
                                    aria-current={
                                        linkActive(entry.href)
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    {entry.title}
                                    <NavCount
                                        count={
                                            entry.badge
                                                ? badges?.[entry.badge]
                                                : undefined
                                        }
                                    />
                                </Link>
                            ),
                        )}
                    </nav>

                    <div className="ml-auto flex items-center gap-1">
                        <NotificationBell className="h-11 min-w-11 text-hms-shell-ink hover:bg-white/10 hover:text-white" />
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    className="h-11 gap-2 px-2 text-hms-shell-ink hover:bg-white/10 hover:text-white"
                                    data-test="user-menu"
                                >
                                    <span className="flex size-7 items-center justify-center rounded-full bg-hms-brass text-xs font-bold text-hms-walnut">
                                        {getInitials(auth.user.name)}
                                    </span>
                                    <span className="hidden text-left text-sm leading-tight md:block">
                                        <span className="block font-semibold">
                                            {auth.user.name}
                                        </span>
                                        <span className="block text-xs text-hms-shell-muted">
                                            {roleLabel}
                                        </span>
                                    </span>
                                    <ChevronDown
                                        className="hidden size-3.5 opacity-80 md:block"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent className="w-56" align="end">
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </header>
            <DutyStrip />
            {breadcrumbs.length > 1 && (
                <div className="border-b border-border">
                    <div className="mx-auto flex h-11 w-full max-w-[1600px] items-center px-4 text-muted-foreground md:px-7">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}
        </>
    );
}

function navItemClass(active: boolean): string {
    return cn(
        'relative inline-flex items-center px-3 text-sm whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-hms-brass focus-visible:outline-solid',
        "after:absolute after:inset-x-3 after:bottom-0 after:h-0.5 after:content-['']",
        active
            ? 'font-semibold text-white after:bg-hms-brass'
            : 'text-hms-shell-muted hover:text-white',
    );
}

function MobileLink({ item, active }: { item: NavLink; active: boolean }) {
    const { badges } = usePage().props;

    return (
        <Link
            href={item.href}
            aria-current={active ? 'page' : undefined}
            className={cn(
                'flex h-11 items-center rounded-md px-3 text-[15px]',
                active
                    ? 'bg-white/10 font-semibold text-white'
                    : 'text-hms-shell-muted hover:bg-white/5 hover:text-white',
            )}
        >
            {item.title}
            <NavCount count={item.badge ? badges?.[item.badge] : undefined} />
        </Link>
    );
}

/** A red count of what is waiting, read out as "3 waiting". */
function NavCount({ count }: { count: number | undefined }) {
    if (!count) {
        return null;
    }

    return (
        <span
            aria-label={`${count} waiting`}
            className="ml-1.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-hms-urgent px-1.5 text-[11px] leading-none font-bold text-white tabular-nums"
        >
            {count > 99 ? '99+' : count}
        </span>
    );
}
