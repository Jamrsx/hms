import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { HotelTitle } from '@/components/hotel-title';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/** The one layout behind every sign-in page: the hotel's brass plate, then the form. */
export default function AuthLayout({
    title = '',
    description = '',
    children,
}: AuthLayoutProps) {
    const { hotel } = usePage().props;

    return (
        <div className="flex min-h-svh flex-col items-center bg-card sm:justify-center sm:bg-background sm:p-8">
            <HotelTitle />
            <div className="w-full bg-card sm:max-w-md sm:overflow-hidden sm:rounded-lg sm:border">
                <header className="flex justify-center bg-hms-walnut px-5 py-6 sm:px-8">
                    <Link
                        href={home()}
                        className="flex min-h-11 max-w-full items-center gap-3 rounded-[3px] bg-hms-brass px-4 py-2 text-hms-plate-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-hms-shell-ink focus-visible:outline-solid"
                    >
                        <AppLogoIcon
                            className="size-6 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="min-w-0 font-display text-2xl leading-tight font-extrabold [overflow-wrap:anywhere]">
                            {hotel.name}
                        </span>
                    </Link>
                </header>

                <main className="px-5 pt-6 pb-8 sm:px-8 [&_:focus-visible]:ring-0 [&_:focus-visible]:outline-2 [&_:focus-visible]:outline-offset-2 [&_:focus-visible]:outline-hms-brass-ink [&_:focus-visible]:outline-solid">
                    <h1 className="text-xl font-semibold text-balance">
                        {title}
                    </h1>
                    {description && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                    <div className="mt-6">{children}</div>
                </main>
            </div>
        </div>
    );
}
