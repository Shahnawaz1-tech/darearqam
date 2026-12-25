import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** Asks before work that was not saved yet is lost. */
export function useUnsaved(unsaved: boolean, question: string) {
    useEffect(() => {
        if (!unsaved) return;
        const stay = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', stay);
        const stop = router.on('before', (event) => {
            const { method, only } = event.detail.visit;

            // A refresh of this page brings new values and loses nothing.
            return method !== 'get' || only.length > 0
                ? undefined
                : window.confirm(question);
        });

        return () => {
            window.removeEventListener('beforeunload', stay);
            stop();
        };
    }, [unsaved, question]);
}
