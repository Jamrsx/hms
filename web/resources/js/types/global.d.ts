import type { Auth } from '@/types/auth';
import type { HmsNotification } from '@/types/notifications';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            auth: Auth;
            hotel: { name: string; timezone: string };
            sidebarOpen: boolean;
            notifications: {
                unread: number;
                latest?: HmsNotification[];
            };
            duty: { onShift: boolean };
            [key: string]: unknown;
        };
    }
}
