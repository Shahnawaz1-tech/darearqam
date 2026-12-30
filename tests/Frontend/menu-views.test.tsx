import type { ReactNode } from 'react';
import { renderToString } from 'react-dom/server';
import { beforeEach, describe, expect, test, vi } from 'vite-plus/test';
import { AppSidebar } from '@/components/app-sidebar';
import { MobileBottomNavigation } from '@/components/mobile/MobileBottomNavigation';
import { MobileNavigationDrawer } from '@/components/mobile/MobileNavigationDrawer';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import i18n from '@/i18n';
import { adminNavigation } from '@/lib/admin-navigation';
import { buildNavigation, homeHref } from '@/lib/navigation';
import { can, menuOf, ROLES, type Role } from './roles';

const page = vi.hoisted(() => ({
    current: { url: '/', props: {} as Record<string, unknown> },
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => page.current,
    Link: ({
        href,
        children,
        ...rest
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a
            href={typeof href === 'string' ? href : href.url}
            data-visit=""
            aria-current={(rest as { 'aria-current'?: 'page' })['aria-current']}
        >
            {children}
        </a>
    ),
    router: { on: () => () => undefined, post: vi.fn(), flushAll: vi.fn() },
}));

// The real one draws into the page's body, which a server has not.
vi.mock('@/components/ui/sheet', () => ({
    Sheet: ({ open, children }: { open: boolean; children: ReactNode }) =>
        open ? children : null,
    SheetContent: ({
        side,
        children,
    }: {
        side: string;
        children: ReactNode;
    }) => <div data-drawer={side}>{children}</div>,
    SheetTitle: ({ children }: { children: ReactNode }) => <h2>{children}</h2>,
}));

async function openAs(
    role: Role,
    url: string,
    locale: 'en' | 'ur' = 'en',
    waitingRegistrations = 0,
) {
    await i18n.changeLanguage(locale);
    page.current = {
        url,
        props: {
            locale,
            direction: locale === 'en' ? 'ltr' : 'rtl',
            auth: {
                user: { id: 1, name: 'Test Person', email: 'test@nav.test' },
                can: can(role),
            },
            tenancy: {
                current: { id: 1, name: 'Test Madrasa', role, logo_url: null },
            },
            waitingRegistrations,
            sidebarOpen: true,
        },
    };
}

const sidebar = (open = true) =>
    renderToString(
        <TooltipProvider>
            <SidebarProvider open={open}>
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );
const drawer = () =>
    renderToString(<MobileNavigationDrawer open onClose={() => undefined} />);
const bottomBar = () =>
    renderToString(
        <MobileBottomNavigation menuOpen={false} onMore={() => undefined} />,
    );
const hrefs = (html: string) =>
    [...html.matchAll(/<a [^>]*?href="([^"]+)"/g)].map((match) => match[1]);
const marked = (html: string) =>
    [
        ...html.matchAll(/<a (?=[^>]*aria-current="page")[^>]*href="([^"]+)"/g),
    ].map((match) => match[1]);

describe('sidebar, drawer and bottom bar', () => {
    beforeEach(() => openAs('owner', '/admin/attendance/id-cards'));

    test('show the page that is open, in its open group', () => {
        for (const html of [sidebar(), drawer()]) {
            expect(html).toContain('Documents &amp; cards');
            expect(marked(html)).toEqual(['/admin/attendance/id-cards']);
        }
    });

    test('show who is signed in, and where', () => {
        for (const html of [sidebar(), drawer()]) {
            expect(html).toContain('Test Madrasa');
            expect(html).toContain('Owner');
        }
        expect(sidebar()).toContain('Test Person');
    });

    test('does not show navigation search in the sidebar or drawer', () => {
        for (const html of [sidebar(), sidebar(false), drawer()]) {
            expect(html).not.toContain('Search navigation');
            expect(html).not.toContain('role="search"');
        }
    });

    test.each(ROLES)('offer %s only pages of the role', async (role) => {
        const permissions = can(role);
        const allowed = permissions['admin.dashboard']
            ? adminNavigation(buildNavigation(permissions), permissions)
                  .flatMap((group) => group.items.map((item) => item.href))
            : Object.values(menuOf(role)).flat();
        await openAs(role, allowed[0]);

        // Closed groups draw no links, so every place is checked for extra ones.
        for (const html of [sidebar(), sidebar(false), drawer(), bottomBar()]) {
            const extra = hrefs(html).filter(
                (href) =>
                    ![...allowed, homeHref(can(role)), '/logout'].includes(
                        href,
                    ),
            );
            expect(extra).toEqual([]);
        }
    });

    test('name the same groups on a phone as on a computer', async () => {
        for (const role of ROLES) {
            await openAs(role, Object.values(menuOf(role)).flat()[0]);
            const rows = (html: string) =>
                [...html.matchAll(/data-nav-row/g)].length;

            expect(rows(drawer())).toBe(rows(sidebar()));
        }
    });

    test('say how many wait for an answer, also while the group is closed', async () => {
        const waits = (html: string) => html.split('Waiting: 3').length - 1;

        await openAs('owner', '/admin/dashboard', 'en', 3);
        for (const html of [sidebar(), drawer()]) expect(waits(html)).toBe(1);

        // Open, it stands beside the page and not a second time on the group.
        await openAs('owner', '/admin/users', 'en', 3);
        for (const html of [sidebar(), drawer()]) {
            expect(waits(html)).toBe(1);
            expect(marked(html)).toEqual(['/admin/users']);
        }

        await openAs('owner', '/admin/users');
        expect(sidebar()).not.toContain('Waiting:');
    });

    test('open from the left in English and from the right in Urdu', async () => {
        expect(sidebar()).toContain('data-side="left"');
        expect(drawer()).toContain('data-drawer="left"');

        await openAs('owner', '/admin/attendance/id-cards', 'ur');

        expect(sidebar()).toContain('data-side="right"');
        expect(drawer()).toContain('data-drawer="right"');
        expect(sidebar()).toContain('شناختی کارڈ');
    });

    test.each([
        ['owner', '/admin/attendance'],
        ['staff', '/teacher/attendance'],
        ['student', '/student/attendance'],
    ] as const)(
        'the register of %s has a name of its own, short on the phone bar',
        async (role, page) => {
            await openAs(role, page);

            for (const html of [sidebar(), drawer()]) {
                expect(html).toContain('Daily attendance');
                expect(marked(html)).toEqual([page]);
            }
            expect(bottomBar()).toContain('>Attendance<');
            expect(bottomBar()).not.toContain('Daily attendance');
        },
    );

    test('the narrow sidebar has one named button for each group', () => {
        const html = sidebar(false);

        for (const name of ['Documents &amp; cards', 'Finance', 'Settings'])
            expect(html).toContain(`aria-label="${name}"`);
        expect(html).not.toContain('data-nav-row');
    });

    test('a student opens the own ID card as a page', async () => {
        await openAs('student', '/student/profile');
        const link = sidebar().match(
            /<a [^>]*href="\/student\/id-card"[^>]*>/,
        )?.[0];

        expect(link).toBeDefined();
        expect(link).toContain('data-visit');
    });

    test('the bottom bar marks its page, or "More" for any other', async () => {
        expect(marked(bottomBar())).toEqual([]);

        await openAs('owner', '/admin/students/4');
        expect(marked(bottomBar())).toEqual(['/admin/students']);
    });
});
