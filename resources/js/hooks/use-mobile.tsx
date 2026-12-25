import { useCallback, useSyncExternalStore } from 'react';

/** Phones use the bottom bar and drawer; tablets a narrow sidebar. */
const MOBILE = '(max-width: 767px)';
const TABLET = '(min-width: 768px) and (max-width: 1023px)';

function useMediaQuery(query: string): boolean {
    const subscribe = useCallback(
        (onChange: () => void) => {
            const list = window.matchMedia(query);
            list.addEventListener('change', onChange);

            return () => list.removeEventListener('change', onChange);
        },
        [query],
    );

    return useSyncExternalStore(
        subscribe,
        () => window.matchMedia(query).matches,
        () => false,
    );
}

export function useIsMobile(): boolean {
    return useMediaQuery(MOBILE);
}

export function useIsTablet(): boolean {
    return useMediaQuery(TABLET);
}
