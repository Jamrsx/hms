import { Head, usePage } from '@inertiajs/react';

/**
 * Refreshes the browser tab title when the hotel name changes. Saving the setting returns to the same
 * page, where Inertia does not build the title again by itself.
 */
export function HotelTitle() {
    const { hotel } = usePage().props;

    return <Head key={hotel.name} />;
}
