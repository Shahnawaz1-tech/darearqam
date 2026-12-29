import { Home } from 'lucide-react';
import type { ReactNode } from 'react';
import { renderToString } from 'react-dom/server';
import { describe, expect, test, vi } from 'vite-plus/test';
import { AdminBreadcrumb } from '@/components/admin/admin-breadcrumb';
import type { NavGroup, NavLink } from '@/lib/navigation';

const { useNavigationMock } = vi.hoisted(() => ({
    useNavigationMock: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
}));
vi.mock('@/hooks/use-navigation', () => ({
    useNavigation: useNavigationMock,
}));
vi.mock('@/lib/i18n', () => ({
    useI18n: () => ({ t: (key: string) => key }),
}));
vi.mock('@/lib/navigation', () => ({
    stepBack: () => ({ href: '/admin', label: 'nav.dashboard' }),
}));

const draw = (key: string, href: string) => {
    const item: NavLink = {
        key,
        href,
        label: 'academicTabs.admissionSettings',
        icon: Home,
        requires: [],
    };
    const group: NavGroup = {
        key: 'settings',
        label: 'nav.settings',
        icon: Home,
        items: [item],
    };
    useNavigationMock.mockReturnValue({
        url: href,
        active: { group, item },
        home: '/admin',
    });

    return renderToString(<AdminBreadcrumb />);
};

describe('admin breadcrumb back button', () => {
    test('is hidden on admission settings', () => {
        const html = draw('admission-settings', '/admin/admission-settings');

        expect(html).not.toContain('mobile.back');
        expect(html).toContain('academicTabs.admissionSettings');
    });

    test('remains available on other admin pages', () => {
        expect(draw('students', '/admin/students')).toContain('mobile.back');
    });
});
