import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    LoginLinksDialog,
    type LoginLinks,
} from '@/components/students/login-links-dialog';

/** Shows the link to choose a password, after a login is made or its password reset. */
export function useNewLogins() {
    const [links, setLinks] = useState<LoginLinks | null>(null);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.admissionAccountSetupSent;
                if (data) setLinks(data);
            }),
        [],
    );

    return (
        links && <LoginLinksDialog {...links} onClose={() => setLinks(null)} />
    );
}
