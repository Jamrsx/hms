import { router, usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { formatStamp } from '@/lib/hms';
import { cn } from '@/lib/utils';
import { timeIn, timeOut } from '@/routes/shifts';

type Props = {
    className?: string;
};

/**
 * A supervisor's own time in / time out. It never blocks their actions; it
 * only decides whether inspection alerts and requests route to them.
 */
export function TimeClock({ className }: Props) {
    const { auth, duty, errors } = usePage().props;
    const [processing, setProcessing] = useState(false);
    const onShift = duty.onShift;
    const error = (errors as Record<string, string | undefined>).shift;

    const toggle = () => {
        const route = onShift ? timeOut : timeIn;

        router.post(
            route.url(),
            { user_id: auth.user.id },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-x-4 gap-y-2',
                className,
            )}
        >
            <p className="flex items-center gap-2 text-sm">
                <Clock
                    className={cn(
                        'size-4 shrink-0',
                        onShift ? 'text-hms-ready' : 'text-hms-brass-ink',
                    )}
                    aria-hidden="true"
                />
                {onShift ? (
                    <span>
                        <span className="font-semibold">On duty.</span>{' '}
                        <span className="text-muted-foreground">
                            Inspection alerts and housekeeping requests come to
                            you.
                        </span>
                    </span>
                ) : (
                    <span>
                        <span className="font-semibold">
                            You're not timed in.
                        </span>{' '}
                        <span className="text-muted-foreground">
                            Inspection alerts and requests go to Front Office
                            until you time in.
                        </span>
                    </span>
                )}
            </p>
            {duty.timedInAt && (
                <dl className="flex flex-wrap gap-2" data-test="shift-times">
                    <ShiftTime
                        label={onShift ? 'Time in' : 'Last time in'}
                        at={duty.timedInAt}
                        active={onShift}
                    />
                    {duty.timedOutAt && (
                        <ShiftTime label="Last time out" at={duty.timedOutAt} />
                    )}
                </dl>
            )}
            <Button
                type="button"
                variant={onShift ? 'outline' : 'default'}
                className="min-h-11 px-5"
                onClick={toggle}
                disabled={processing}
                data-test="time-clock"
            >
                {onShift ? 'Time out' : 'Time in'}
            </Button>
            {error && (
                <p role="alert" className="w-full text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

/** One large shift time; green while the shift is running. */
function ShiftTime({
    label,
    at,
    active = false,
}: {
    label: string;
    at: string;
    active?: boolean;
}) {
    return (
        <div
            className={cn(
                'rounded-md px-4 py-2',
                active
                    ? 'bg-hms-ready text-white'
                    : 'bg-hms-walnut text-hms-shell-ink',
            )}
        >
            <dt className="text-sm font-semibold">{label}</dt>
            <dd className="font-display text-3xl leading-none font-extrabold whitespace-nowrap tabular-nums">
                {formatStamp(at)}
            </dd>
        </div>
    );
}
