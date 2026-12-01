import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** Closing a notification must not also close the dialog or panel under it. */
export function keepOpenOnToast(event: CustomEvent<{ originalEvent: Event }>) {
    const target = event.detail.originalEvent.target;

    if (target instanceof Element && target.closest('[data-sonner-toaster]')) {
        event.preventDefault();
    }
}
