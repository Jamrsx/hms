import { router, usePage } from '@inertiajs/react';
import { Clock } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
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
