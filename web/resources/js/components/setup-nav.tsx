import { Link, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { index as categories } from '@/routes/setup/categories';
import { index as devices } from '@/routes/setup/devices';
import { index as floors } from '@/routes/setup/floors';
import { edit as hotel } from '@/routes/setup/hotel';
import { index as rooms } from '@/routes/setup/rooms';

const items = [
    { title: 'Rooms', href: rooms() },
    { title: 'Floors', href: floors() },
    { title: 'Categories', href: categories() },
    { title: 'Devices', href: devices() },
    { title: 'Hotel', href: hotel() },
];

export default function SetupNav() {
    const { url } = usePage();
    const path = url.split('?')[0];

    return (
        <nav
            aria-label="Setup"
            className="mb-5 flex flex-wrap gap-2 border-b pb-3"
        >
            {items.map((item) => (
                <Link
                    key={item.title}
                    href={item.href}
                    aria-current={path === item.href.url ? 'page' : undefined}
                    className={cn(
                        'inline-flex h-11 items-center rounded-md px-4 text-sm font-medium',
                        path === item.href.url
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted',
                    )}
                >
                    {item.title}
                </Link>
            ))}
        </nav>
    );
}
