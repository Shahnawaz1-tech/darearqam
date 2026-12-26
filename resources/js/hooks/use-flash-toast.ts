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

    // These can stop any form, so no form has its own place to show them.
    useEffect(() => {
        return router.on('error', (event) => {
            const { errors } = event.detail;
            const message =
                errors.madrasa ??
                errors.student_limit ??
                errors.staff_limit ??
                errors.branch_limit;

            if (message) toast.error(message);
        });
    }, []);
}
