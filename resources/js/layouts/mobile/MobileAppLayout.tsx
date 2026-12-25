import {
    createContext,
    useCallback,
    useContext,
    useLayoutEffect,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import { AdminBreadcrumb } from '@/components/admin/admin-breadcrumb';
import { MobileBottomNavigation } from '@/components/mobile/MobileBottomNavigation';
import { MobileHeader } from '@/components/mobile/MobileHeader';
import { MobileNavigationDrawer } from '@/components/mobile/MobileNavigationDrawer';

type MobileLayoutContextValue = {
    openDrawer: () => void;
    /** Pages that render their own MobilePageHeader hide the default header. */
    registerPageHeader: () => () => void;
};

const MobileLayoutContext = createContext<MobileLayoutContextValue | null>(
    null,
);

export function useMobileLayout(): MobileLayoutContextValue {
    const value = useContext(MobileLayoutContext);
    if (!value) {
        return { openDrawer: () => {}, registerPageHeader: () => () => {} };
    }

    return value;
}

/** Hides the layout's default header while a page supplies its own. */
export function usePageHeaderRegistration() {
    const { registerPageHeader } = useMobileLayout();
    useLayoutEffect(() => registerPageHeader(), [registerPageHeader]);
}

/**
 * Mobile shell: plum header, scrollable cream body, bottom navigation and
 * slide-in drawer. Rendered below the `md` breakpoint instead of the desktop
 * sidebar layout.
 */
export default function MobileAppLayout({ children }: { children: ReactNode }) {
    const [drawerOpen, setDrawerOpen] = useState(false);
    const [customHeaders, setCustomHeaders] = useState(0);

    const registerPageHeader = useCallback(() => {
        setCustomHeaders((count) => count + 1);

        return () => setCustomHeaders((count) => Math.max(0, count - 1));
    }, []);

    const context = useMemo(
        () => ({ openDrawer: () => setDrawerOpen(true), registerPageHeader }),
        [registerPageHeader],
    );

    return (
        <MobileLayoutContext.Provider value={context}>
            <div className="min-h-svh bg-page text-foreground">
                {customHeaders === 0 && (
                    <MobileHeader onMenu={() => setDrawerOpen(true)} />
                )}
                {/* A page with its own header has its own way back. */}
                {customHeaders === 0 && <AdminBreadcrumb phone />}
                <main className="min-w-0 overflow-x-clip pb-[calc(4.75rem+env(safe-area-inset-bottom))]">
                    {children}
                </main>
                <MobileBottomNavigation
                    menuOpen={drawerOpen}
                    onMore={() => setDrawerOpen(true)}
                />
                <MobileNavigationDrawer
                    open={drawerOpen}
                    onClose={() => setDrawerOpen(false)}
                />
            </div>
        </MobileLayoutContext.Provider>
    );
}
