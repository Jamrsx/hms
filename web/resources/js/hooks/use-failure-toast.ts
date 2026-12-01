import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

const FAILED = "That didn't work";
const DURATION = 8000;

const STATUS_MESSAGES: Record<number, string> = {
    401: 'You are signed out. Sign in again.',
    403: "You aren't allowed to do that.",
    404: 'That no longer exists. Refresh the page.',
    413: 'Those files are too large.',
    419: 'This page expired. Refresh it and try again.',
    429: 'Too many tries. Wait a minute and try again.',
    503: 'The system is being updated. Try again soon.',
};

/**
 * Tells the user when something they did failed: refused or invalid input, an
 * error response, or no answer at all.
 *
 * Polls keep the page's errors and report them again every few seconds, so
 * only errors from the user's own actions (anything but a GET) are shown.
 */
export function useFailureToast(): void {
    useEffect(() => {
        const actions = new Set<string>();

        // One id, so a failing poll updates its message instead of stacking up.
        const connectionFailed = () =>
            actions.size > 0
                ? toast.error("Couldn't confirm your action", {
                      description:
                          'The connection was lost. Check whether it went through before trying again.',
                      duration: DURATION,
                  })
                : toast.error("Can't reach the system", {
                      id: 'connection',
                      description:
                          'What you see may be out of date. Check your connection.',
                      duration: DURATION,
                  });

        const stops = [
            router.on('start', ({ detail: { visit } }) => {
                if (visit.method !== 'get') {
                    actions.add(visit.id);
                }
            }),
            router.on('finish', ({ detail: { visit } }) => {
                actions.delete(visit.id);
            }),
            router.on('error', ({ detail: { errors, visitId } }) => {
                if (visitId === undefined || !actions.has(visitId)) {
                    return;
                }

                // A form with an error bag nests its messages one level down.
                const messages = Object.values(
                    errors as Record<string, string | Record<string, string>>,
                ).flatMap((error) =>
                    typeof error === 'string' ? [error] : Object.values(error),
                );

                toast.error(FAILED, {
                    description:
                        [...new Set(messages)].join(' ') ||
                        'Check what you entered and try again.',
                    duration: DURATION,
                });
            }),
            router.on('httpException', (event) => {
                const { status } = event.detail.response;

                toast.error(
                    actions.size > 0 ? FAILED : "Couldn't load the latest",
                    {
                        id: actions.size > 0 ? undefined : 'connection',
                        description:
                            STATUS_MESSAGES[status] ??
                            'Something went wrong in the system. Refresh the page and check before trying again.',
                        duration: DURATION,
                    },
                );

                // While developing, keep Laravel's error page as well.
                if (!import.meta.env.DEV) {
                    event.preventDefault();
                }
            }),
            router.on('networkError', (event) => {
                event.preventDefault();
                connectionFailed();
            }),
        ];

        return () => stops.forEach((stop) => stop());
    }, []);
}
