import { expect, test } from 'vite-plus/test';
import { adminNavigation } from '@/lib/admin-navigation';
import { buildNavigation, findActiveNavItem } from '@/lib/navigation';
import { can } from './roles';

test('admin sections follow the daily workflow and retain existing links', () => {
    const permissions = { ...can('owner'), 'library.work': true, 'hostel.work': true };
    const original = buildNavigation(permissions);
    const groups = adminNavigation(original, permissions);
    expect(groups.slice(0, 6).map(({ key }) => key)).toEqual([
        'overview',
        'admissions',
        'academics',
        'students',
        'quran',
        'attendance',
    ]);
    const keys = groups.flatMap(({ items }) => items.map(({ key }) => key));
    expect(new Set(keys).size).toBe(keys.length);
    for (const item of original.flatMap(({ items }) => items)) expect(keys).toContain(item.key);
    expect(groups.find(({ key }) => key === 'library')?.items[0].href).toBe('/library');
    expect(groups.find(({ key }) => key === 'hostel')?.items[0].href).toBe('/hostel');
    expect(findActiveNavItem(groups, '/admin/attendance/id-cards')?.group.key).toBe('documents');
    for (const [key, path] of [
        ['academic-sessions', '/admin/academic-sessions'],
        ['classes', '/admin/classes'],
        ['sections', '/admin/sections'],
        ['subjects', '/admin/subjects'],
    ]) {
        expect(findActiveNavItem(groups, `${path}/123/edit`)?.group.key).toBe('settings');
        expect(groups.find(({ key }) => key === 'academics')?.items.some((item) => item.key === key)).toBe(false);
        expect(keys.filter((item) => item === key)).toHaveLength(1);
    }
});

test('admin sections do not add unavailable modules', () => {
    const permissions = { 'admin.dashboard': true } as const;
    const groups = adminNavigation(buildNavigation(permissions), permissions);
    expect(groups.some(({ key }) => key === 'library' || key === 'hostel' || key === 'quran')).toBe(
        false,
    );
});


test('finance shows fee setup before fee challans', () => {
    const permissions = can('owner');
    const groups = adminNavigation(buildNavigation(permissions), permissions);
    expect(groups.find(({ key }) => key === 'finance')?.items.slice(0, 2).map(({ key }) => key))
        .toEqual(['fee-setup', 'fees']);
});


test('admission settings follows all settings', () => {
    const permissions = can('owner');
    const groups = adminNavigation(buildNavigation(permissions), permissions);
    expect(groups.find(({ key }) => key === 'settings')?.items.slice(0, 2).map(({ key }) => key))
        .toEqual(['all-settings', 'admission-settings']);
});
