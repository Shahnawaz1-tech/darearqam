import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](data.message);
        });
    }, []);

    // These two can stop any form, so no form has its own place to show them.
    useEffect(() => {
        return router.on('error', (event) => {
            const { madrasa, student_limit: limit } = event.detail.errors;
            const message = madrasa ?? limit;

            if (message) toast.error(message);
        });
    }, []);
}
