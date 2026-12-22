import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import i18n from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import StudentLayout from '@/layouts/student-layout';
import TeacherLayout from '@/layouts/teacher-layout';
import { I18nextProvider } from 'react-i18next';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { PwaRuntime } from '@/components/pwa-runtime';

if (typeof window !== 'undefined' && import.meta.env.VITE_REVERB_APP_KEY) {
    (window as Window & { Pusher?: typeof Pusher }).Pusher = Pusher;
    (window as Window & { Echo?: unknown }).Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
        forceTLS:
            (import.meta.env.VITE_REVERB_SCHEME ||
                window.location.protocol.replace(':', '')) === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('madrasa/'):
            case name === 'landing':
            case name === 'legal':
            case name === 'invitations':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('student/'):
                return StudentLayout;
            case name.startsWith('teacher/'):
                return TeacherLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <I18nextProvider i18n={i18n}>
                <TooltipProvider delayDuration={0}>
                    {app}
                    <Toaster />
                    <PwaRuntime />
                </TooltipProvider>
            </I18nextProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
