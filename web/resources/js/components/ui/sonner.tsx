import { useFailureToast } from '@/hooks/use-failure-toast';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    useFlashToast();
    useFailureToast();

    return (
        <Sonner
            theme="light"
            className="toaster group"
            position="top-center"
            richColors
            closeButton
            // An open dialog turns off pointer events on the rest of the page.
            toastOptions={{ style: { pointerEvents: 'auto' } }}
            style={
                {
                    '--normal-bg': 'var(--popover)',
                    '--normal-text': 'var(--popover-foreground)',
                    '--normal-border': 'var(--border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
