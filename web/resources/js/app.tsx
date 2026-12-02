import type { SharedPageProps } from '@inertiajs/core';
import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { pageTitle, setHotelTimeZone } from '@/lib/hms';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

void createInertiaApp({
    title: (title, { props }) =>
        pageTitle(title, (props as Partial<SharedPageProps>).hotel?.name),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app, { page }) {
        setHotelTimeZone(page.props.hotel?.timezone);

        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#b08d57',
        delay: 150,
        showSpinner: false,
    },
});

// Light theme only, whatever the device or an older saved choice says.
initializeTheme();
