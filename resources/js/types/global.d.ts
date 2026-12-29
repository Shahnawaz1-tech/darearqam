import type { Auth, Tenancy } from '@/types';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            locale: 'en' | 'ur' | 'ar';
            madrasaTimezone: string;
            direction: 'ltr' | 'rtl';
            supportedLocales: {
                value: 'en' | 'ur' | 'ar';
                label: string;
                native: string;
                direction: 'ltr' | 'rtl';
            }[];
            auth: Auth;
            tenancy: Tenancy;
            /** The madrasa whose own address this is, known also before signing in. */
            madrasaHost: {
                name: string;
                logo_url: string;
                website: boolean;
            } | null;
            sidebarOpen: boolean;
            pendingInvitations: number;
            /** People who registered and wait for this person's answer. */
            waitingRegistrations: number;
            [key: string]: unknown;
        };
    }
}
