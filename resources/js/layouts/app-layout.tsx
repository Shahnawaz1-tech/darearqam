import { AccessBanner } from '@/components/access-banner';
import { InvitationBanner } from '@/components/invitation-banner';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            <AccessBanner />
            <InvitationBanner />
            {children}
        </AppLayoutTemplate>
    );
}
