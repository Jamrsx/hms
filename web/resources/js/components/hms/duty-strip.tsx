import { usePage } from '@inertiajs/react';
import { TimeClock } from '@/components/hms/time-clock';
import { cn } from '@/lib/utils';

/**
 * Thin strip under the top bar carrying the supervisor's duty state and time
 * clock. Front Office is always on the desk, so it renders nothing for them.
 */
export function DutyStrip() {
    const { auth, duty } = usePage().props;

    if (auth.user.role !== 'supervisor') {
        return null;
    }

    return (
        <div
            className={cn(
                'border-b',
                duty.onShift
                    ? 'border-border bg-card'
                    : 'border-hms-brass/40 bg-hms-brass-wash',
            )}
            data-test="duty-strip"
        >
            <div className="mx-auto w-full max-w-[1600px] px-4 py-2 md:px-7">
                <TimeClock />
            </div>
        </div>
    );
}
