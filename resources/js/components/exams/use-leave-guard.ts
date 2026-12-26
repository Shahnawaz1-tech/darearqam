import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { useI18n } from '@/lib/i18n';

/** Asks before leaving a page that has something typed but not saved. */
export function useLeaveGuard(dirty: boolean) {
    const { t } = useI18n();
    const question = t('exams.leaveUnsaved');

    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);
        const stop = router.on('before', (event) => {
            if (
                event.detail.visit.method === 'get' &&
                !window.confirm(question)
            ) {
                event.preventDefault();
            }
        });

        return () => {
            window.removeEventListener('beforeunload', warn);
            stop();
        };
    }, [dirty, question]);
}
