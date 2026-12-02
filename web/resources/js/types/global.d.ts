import type { Auth } from "@/types/auth";
import type { HmsNotification } from "@/types/notifications";

declare module "react" {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module "@inertiajs/core" {
    export interface InertiaConfig {
        sharedPageProps: {
            auth: Auth;
            hotel: { name: string; timezone: string };
            sidebarOpen: boolean;
            badges: {
                inspections: number;
                problems: number;
                requests: number;
            } | null;
            notifications: {
                unread: number;
                latest?: HmsNotification[];
            };
            duty: {
                onShift: boolean;
                /** The latest shift's times; null when there is none. */
                timedInAt: string | null;
                timedOutAt: string | null;
            };
            [key: string]: unknown;
        };
    }
}
