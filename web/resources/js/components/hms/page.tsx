import type { ReactNode } from 'react';

/** Width, spacing and heading shared by the work screens. */
export function Page({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <div className="hms-enter mx-auto w-full max-w-[1600px] px-4 pt-5 pb-10 md:px-7">
            <h1 className="text-xl font-semibold">{title}</h1>
            <p className="mb-4 text-sm text-muted-foreground">{description}</p>
            {children}
        </div>
    );
}
