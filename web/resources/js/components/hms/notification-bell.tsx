import { router, usePage, usePoll } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatAgo } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { readAll, read } from '@/routes/notifications';
import type { HmsNotification } from '@/types/notifications';

export function NotificationBell({ className }: { className?: string }) {
    const { notifications } = usePage().props;
    const [open, setOpen] = useState(false);
    const latest = notifications.latest;

    usePoll(10000, { only: ['notifications'] });

    const handleOpenChange = (next: boolean) => {
        setOpen(next);

        if (next) {
            router.reload({ only: ['notifications'] });
        }
    };

    const openItem = (item: HmsNotification) => {
        const visit = () => router.visit(item.data.url);

        if (item.read_at) {
            visit();

            return;
        }

        router.post(
            read.url(item.id),
            {},
            { preserveScroll: true, onSuccess: visit },
        );
    };

    return (
        <DropdownMenu open={open} onOpenChange={handleOpenChange}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className={cn('relative gap-1.5', className)}
                    aria-label={`Notifications, ${notifications.unread} unread`}
                    data-test="notification-bell"
                >
                    <Bell className="size-4" aria-hidden="true" />
                    <span className="text-xs font-medium tabular-nums">
                        {notifications.unread > 99
                            ? '99+'
                            : notifications.unread}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80">
                <div className="flex items-center justify-between">
                    <DropdownMenuLabel>Notifications</DropdownMenuLabel>
                    {notifications.unread > 0 && (
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    readAll.url(),
                                    {},
                                    {
                                        preserveScroll: true,
                                        only: ['notifications'],
                                    },
                                )
                            }
                        >
                            Mark all read
                        </Button>
                    )}
                </div>
                <DropdownMenuSeparator />
                {latest === undefined ? (
                    <p className="px-2 py-3 text-sm text-muted-foreground">
                        Loading...
                    </p>
                ) : latest.length === 0 ? (
                    <p className="px-2 py-3 text-sm text-muted-foreground">
                        No notifications.
                    </p>
                ) : (
                    <div className="max-h-96 overflow-y-auto">
                        {latest.map((item) => (
                            <DropdownMenuItem
                                key={item.id}
                                onSelect={() => openItem(item)}
                                className="flex flex-col items-start gap-0.5"
                            >
                                <span
                                    className={
                                        item.read_at
                                            ? 'text-sm'
                                            : 'text-sm font-semibold'
                                    }
                                >
                                    {item.read_at ? null : (
                                        <span className="mr-1 text-xs uppercase">
                                            New
                                        </span>
                                    )}
                                    {item.data.title}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {item.data.body}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {formatAgo(item.created_at)}
                                </span>
                            </DropdownMenuItem>
                        ))}
                    </div>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
