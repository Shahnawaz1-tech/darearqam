import React from 'react';
import { createRoot } from 'react-dom/client';
import { I18nextProvider } from 'react-i18next';
import { Toaster } from 'sonner';
import { Workspace } from '@/components/offline/workspace';
import { initializeTheme } from '@/hooks/use-appearance';
import i18n from '@/i18n';

initializeTheme();

createRoot(document.getElementById('offline-root')!).render(
    <React.StrictMode>
        <I18nextProvider i18n={i18n}>
            <Workspace />
            <Toaster position="top-center" richColors />
        </I18nextProvider>
    </React.StrictMode>,
);
