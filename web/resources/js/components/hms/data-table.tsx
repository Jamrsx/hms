import type { ReactNode } from 'react';
import { surfaceClass } from '@/lib/styles';
import { cn } from '@/lib/utils';

/**
 * A table on its card. On narrow screens it scrolls sideways inside a labelled
 * area that can also be reached and scrolled with the keyboard.
 */
export function DataTable({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            // Relative, so screen-reader-only text in a cell scrolls here instead of widening the page.
            className={cn(surfaceClass, 'relative overflow-x-auto')}
        >
            <table className="w-full min-w-[40rem] text-left text-sm tabular-nums [&_tbody]:divide-y [&_td]:px-3 [&_td]:py-2 [&_th]:px-3 [&_th]:py-2.5 [&_th]:font-semibold [&_thead_tr]:border-b [&_thead_tr]:bg-hms-brass-wash [&_thead_tr]:text-hms-brass-ink">
                {children}
            </table>
        </div>
    );
}
