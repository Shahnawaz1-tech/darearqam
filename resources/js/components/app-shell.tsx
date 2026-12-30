import { usePage } from '@inertiajs/react';
import { useState, type CSSProperties, type ReactNode } from 'react';
import { SidebarProvider } from '@/components/ui/sidebar';
import { useIsTablet } from '@/hooks/use-mobile';
import type { AppVariant } from '@/types';

type Props = {
    children: ReactNode;
    variant?: AppVariant;
};

export function AppShell({ children, variant = 'sidebar' }: Props) {
    const { url, props } = usePage();
    const isTablet = useIsTablet();
    const [isOpen, setIsOpen] = useState(props.sidebarOpen);
    const [isOpenOnTablet, setIsOpenOnTablet] = useState(false);
    const [openedUrl, setOpenedUrl] = useState(url);

    // A tablet has little room: the menu starts narrow and closes after each choice.
    if (openedUrl !== url) {
        setOpenedUrl(url);
        setIsOpenOnTablet(false);
    }

    if (variant === 'header') {
        return (
            <div className="flex min-h-screen w-full flex-col">{children}</div>
        );
    }

    return (
        <SidebarProvider
            open={isTablet ? isOpenOnTablet : isOpen}
            onOpenChange={isTablet ? setIsOpenOnTablet : setIsOpen}
            style={{
                '--sidebar-width-icon': '4rem',
                ...(props.auth.can?.['admin.dashboard'] ? { '--sidebar-width': '18rem' } : {}),
            } as CSSProperties}
        >
            {children}
        </SidebarProvider>
    );
}
