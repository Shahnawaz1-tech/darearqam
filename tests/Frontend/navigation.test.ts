import { describe, expect, test } from 'vite-plus/test';
import {
    buildNavigation,
    findActiveNavItem,
    homeHref,
    stepBack,
    type NavGroup,
} from '@/lib/navigation';
import { can, menuOf, ROLES } from './roles';

const links = (groups: NavGroup[]) =>
    Object.fromEntries(
        groups.map((group) => [group.key, group.items.map(({ href }) => href)]),
    );
const activeFor = (role: (typeof ROLES)[number], url: string) => {
    const active = findActiveNavItem(buildNavigation(can(role)), url);

    return active && `${active.group.key}/${active.item.key}`;
};

describe('the menu of each role', () => {
    test.each(ROLES)('%s sees exactly the pages of the role', (role) => {
        expect(links(buildNavigation(can(role)))).toEqual(menuOf(role));
    });

    test.each(ROLES)('%s has no empty group and no page twice', (role) => {
        const groups = buildNavigation(can(role));
        const hrefs = groups.flatMap(({ items }) => items.map((i) => i.href));

        expect(groups.filter(({ items }) => items.length === 0)).toEqual([]);
        expect(new Set(hrefs).size).toBe(hrefs.length);
    });

    test('students and parents get no page of the administration', () => {
        for (const role of ['student', 'parent'] as const) {
            const hrefs = Object.values(links(buildNavigation(can(role))));

            expect(hrefs.flat().filter((h) => h.startsWith('/admin'))).toEqual(
                [],
            );
        }
    });

    test('without permissions there is no menu', () => {
        expect(buildNavigation({})).toEqual([]);
        expect(
            buildNavigation({
                'admin.dashboard': false,
                'attendance.view': false,
            }),
        ).toEqual([]);
    });

    test('the people of the platform get a menu of their own, each with their own part', () => {
        const all = {
            'platform.view': true,
            'platform.manage': true,
            'platform.money': true,
            'platform.help': true,
        };
        const owner = { ...can('owner'), ...all };

        expect(links(buildNavigation(all, '/platform'))).toEqual({
            platform: [
                '/platform',
                '/platform/madrasas',
                '/platform/plans',
                '/platform/invoices',
                '/platform/payments',
                '/platform/reports',
                '/platform/demo-requests',
                '/platform/site',
                '/platform/domains',
                '/platform/staff',
                '/platform/activity',
                '/platform/server',
            ],
            account: ['/settings/profile'],
        });
        expect(
            links(
                buildNavigation(
                    { 'platform.view': true, 'platform.money': true },
                    '/platform',
                ),
            ).platform,
        ).toEqual([
            '/platform',
            '/platform/madrasas',
            '/platform/invoices',
            '/platform/payments',
            '/platform/reports',
        ]);
        expect(
            links(
                buildNavigation(
                    { 'platform.view': true, 'platform.help': true },
                    '/platform',
                ),
            ).platform,
        ).toEqual([
            '/platform',
            '/platform/madrasas',
            '/platform/demo-requests',
        ]);
        expect(homeHref({ 'platform.view': true })).toBe('/platform');
        // On the platform pages the menu of the madrasa steps aside.
        expect(links(buildNavigation(owner, '/platform'))).not.toHaveProperty(
            'students',
        );
        for (const role of ROLES)
            expect(menuOf(role)).not.toHaveProperty('platform');
    });

    test('home is the dashboard of the role', () => {
        expect(homeHref(can('owner'))).toBe('/admin/dashboard');
        expect(homeHref(can('staff'))).toBe('/staff/dashboard');
        expect(homeHref(can('student'))).toBe('/student/dashboard');
        expect(homeHref(can('parent'))).toBe('/parent/dashboard');
        expect(homeHref(can('accountant'))).toBe('/admin/fees');
        // From here the server sends the operator on to the syllabus.
        expect(homeHref(can('computer_operator'))).toBe('/dashboard');
    });
});

describe('ID cards', () => {
    const page = '/admin/attendance/id-cards';

    test.each(['owner', 'admin', 'branch_admin'] as const)(
        '%s finds them first under documents, and nowhere else',
        (role) => {
            const menu = links(buildNavigation(can(role)));

            expect(menu.documents[0]).toBe(page);
            expect(
                Object.keys(menu).filter((key) => menu[key].includes(page)),
            ).toEqual(['documents']);
            expect(menu.attendance).toContain('/attendance/scan');
        },
    );

    test('nobody else is offered the page of the administration', () => {
        const others = ROLES.filter(
            (role) => !['owner', 'admin', 'branch_admin'].includes(role),
        );

        for (const role of others)
            expect(Object.values(menuOf(role)).flat()).not.toContain(page);
    });

    test('a person finds their own card under their account', () => {
        expect(menuOf('student').account).toContain('/student/id-card');
        expect(menuOf('staff').account).toContain('/staff/id-card');
        for (const role of ['owner', 'admin', 'branch_admin'] as const)
            expect(Object.values(menuOf(role)).flat()).not.toContain(
                '/student/id-card',
            );
    });
});

describe('users and approvals', () => {
    test.each(['owner', 'admin', 'branch_admin', 'staff', 'member'] as const)(
        '%s finds them under the account, not under the settings',
        (role) => {
            const menu = links(buildNavigation(can(role)));
            const found = Object.keys(menu).filter((key) =>
                menu[key].some((href) => href.startsWith('/admin/user')),
            );

            expect(found).toEqual(['account']);
            // A registration has no branch yet, so a branch admin does not decide.
            expect(menu.account.includes('/admin/user-approvals')).toBe(
                role !== 'branch_admin',
            );
        },
    );
});

describe('the open page', () => {
    test.each([
        ['/admin/dashboard', 'overview/admin-dashboard'],
        ['/admin/students', 'students/students'],
        ['/admin/students/12/edit', 'students/students'],
        ['/admin/students?class_id=3&page=2', 'students/students'],
        ['/admin/students/', 'students/students'],
        // The closer of two that fit, never both.
        ['/admin/attendance', 'attendance/admin-attendance'],
        ['/admin/attendance/history', 'attendance/admin-attendance'],
        ['/admin/attendance/dashboard', 'attendance/attendance-dashboard'],
        [
            '/admin/attendance/parent-reports',
            'attendance/attendance-parent-reports',
        ],
        ['/admin/attendance/id-cards', 'documents/id-cards'],
        ['/admin/attendance/id-cards?type=staff', 'documents/id-cards'],
        ['/admin/documents/id-cards', 'documents/id-cards'],
        ['/admin/documents/result-cards', 'documents/result-cards'],
        ['/admin/settings/attendance-alerts', 'settings/attendance-alerts'],
        ['/admin/settings', 'settings/all-settings'],
        ['/admin/settings/madrasa', 'settings/branding'],
        ['/admin/homepage', 'settings/homepage'],
        ['/admin/admission-settings', 'settings/admission-settings'],
        ['/admin/admission-settings?tab=form', 'settings/admission-settings'],
        ['/admin/users', 'account/users'],
        ['/admin/users?role=parent&page=2', 'account/users'],
        ['/admin/user-approvals', 'account/user-approvals'],
        ['/admin/user-approvals/7', 'account/user-approvals'],
        ['/settings/appearance', 'account/profile'],
    ])('%s belongs to %s', (url, item) => {
        expect(activeFor('owner', url)).toBe(item);
    });

    test('every link of the menu marks itself', () => {
        for (const role of ROLES) {
            const groups = buildNavigation(can(role));

            for (const item of groups.flatMap(({ items }) => items))
                expect(findActiveNavItem(groups, item.href)?.item.key).toBe(
                    item.key,
                );
        }
    });

    test('each item of a teacher is a page of its own, not a place on the dashboard', () => {
        for (const role of ['staff', 'member'] as const) {
            const items = buildNavigation(can(role)).flatMap(
                (group) => group.items,
            );

            expect(items.filter(({ href }) => href.includes('#'))).toEqual([]);
        }
        expect(activeFor('staff', '/teacher/classes/7?view=exams')).toBe(
            'academics/teacher-classes',
        );
        expect(activeFor('staff', '/teacher/performance?class_id=7')).toBe(
            'exams/teacher-performance',
        );
        expect(activeFor('staff', '/teacher/notices?page=2')).toBe(
            'communication/teacher-announcements',
        );
        // An old bookmark still opens the dashboard.
        expect(activeFor('staff', '/staff/dashboard#classes')).toBe(
            'overview/staff-dashboard',
        );
    });

    test('a name that only begins the same is another page', () => {
        expect(activeFor('owner', '/admin/studentship')).toBeNull();
        expect(activeFor('owner', '/somewhere-else')).toBeNull();
    });

    test('a parent reading about a child stays on the dashboard', () => {
        expect(activeFor('parent', '/parent/children/7/fees')).toBe(
            'overview/parent-dashboard',
        );
    });
});

describe('one step back', () => {
    const back = (role: (typeof ROLES)[number], url: string) => {
        const groups = buildNavigation(can(role));

        return (
            stepBack(findActiveNavItem(groups, url)!, url, homeHref(can(role)))
                ?.href ?? null
        );
    };

    test.each([
        ['/admin/admissions', '/admin/students'],
        ['/admin/admissions?from=2026-12-01', '/admin/students'],
        ['/admin/admissions/reports', '/admin/admissions'],
        ['/admin/admission-applications/5', '/admin/admission-applications'],
        ['/admin/students', '/admin/dashboard'],
        ['/admin/students/7?tab=fees', '/admin/students'],
        ['/admin/homepage', '/admin/settings'],
        ['/admin/admission-settings?tab=form', '/admin/settings'],
        ['/admin/users', '/admin/dashboard'],
        ['/admin/user-approvals', '/admin/users'],
        ['/admin/user-approvals/7', '/admin/user-approvals'],
        ['/admin/dashboard', null],
    ])('from %s to %s', (from, to) => {
        expect(back('owner', from)).toBe(to);
    });

    test('nobody is sent to a page they may not open', () => {
        for (const role of ROLES) {
            const groups = buildNavigation(can(role));
            const open = groups.flatMap(({ items }) =>
                items.map((i) => i.href),
            );

            for (const href of open) {
                const to = back(role, href);
                expect(
                    to === null || [...open, '/dashboard'].includes(to),
                ).toBe(true);
            }
        }
    });
});
