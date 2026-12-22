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
            direction: 'ltr' | 'rtl';
            supportedLocales: {
                value: 'en' | 'ur' | 'ar';
                label: string;
                native: string;
                direction: 'ltr' | 'rtl';
            }[];
            auth: Auth;
            tenancy: Tenancy;
            sidebarOpen: boolean;
            pendingInvitations: number;
            [key: string]: unknown;
        };
    }
}
