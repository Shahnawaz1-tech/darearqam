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
import { PwaRuntime } from '@/components/pwa-runtime';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title, page) => {
        // The platform is not one of the madrasas, also for someone who is in one.
        if (page.component.startsWith('platform/')) {
            return `${title} - ${i18n.t('platform.brand')}`;
        }
        // A madrasa's website and office carry its name, not the software's.
        const site = page.props.site as { name?: string } | undefined;
        const tenancy = page.props.tenancy as
            | { current: { name: string } | null }
            | undefined;
        const host = page.props.madrasaHost as { name: string } | null;
        const name =
            site?.name || tenancy?.current?.name || host?.name || appName;

        return title && title !== name ? `${title} - ${name}` : name;
    },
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
