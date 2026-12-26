import type { ReactNode } from 'react';
import { renderToString } from 'react-dom/server';
import { describe, expect, test, vi } from 'vite-plus/test';
import {
    isFiltered,
    StudentRecords,
    type StudentRow,
} from '@/components/students/student-records';
import i18n from '@/i18n';

const page = vi.hoisted(() => ({
    current: { url: '/admin/students', props: {} as Record<string, unknown> },
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => page.current,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
    router: { on: () => () => undefined, get: vi.fn(), visit: vi.fn() },
}));

const student = (change: Partial<StudentRow> = {}): StudentRow => ({
    id: 7,
    name: 'Bilal',
    father_name: 'Ahmad',
    admission_number: 'DEA-1',
    roll_number: 'R-9',
    status: 'active',
    class: { id: 1, name: 'Nazra' },
    section: null,
    admitted_at: '2026-12-25',
    deleted_at: null,
    photo_url: null,
    student_login: null,
    parent_login: null,
    ...change,
});

async function list(
    rows: StudentRow[],
    {
        locale = 'en',
        pages = 1,
        current = 1,
        canManage = true,
    }: {
        locale?: 'en' | 'ur';
        pages?: number;
        current?: number;
        canManage?: boolean;
    } = {},
) {
    await i18n.changeLanguage(locale);
    page.current.props = {
        locale,
        direction: locale === 'en' ? 'ltr' : 'rtl',
    };
    const url = (number: number) =>
        number >= 1 && number <= pages ? `?page=${number}` : null;

    return renderToString(
        <StudentRecords
            students={{
                data: rows,
                current_page: current,
                last_page: pages,
                from: rows.length ? 1 : null,
                to: rows.length || null,
                total: rows.length,
                prev_page_url: url(current - 1),
                next_page_url: url(current + 1),
                links: [
                    // Laravel words the arrows in the reader's language.
                    {
                        url: url(current - 1),
                        label: '&laquo; پچھلا',
                        active: false,
                    },
                    ...Array.from({ length: pages }, (_, index) => ({
                        url: url(index + 1),
                        label: String(index + 1),
                        active: index + 1 === current,
                    })),
                    {
                        url: url(current + 1),
                        label: 'اگلا &raquo;',
                        active: false,
                    },
                ],
            }}
            filters={{ sort: 'admission_number', direction: 'asc' }}
            classes={[]}
            sections={[]}
            sessions={[]}
            branches={[]}
            loading={false}
            selected={[]}
            canManage={canManage}
            canArchive={canManage}
            onFilter={() => undefined}
            onClear={() => undefined}
            onSelect={() => undefined}
            onPromote={() => undefined}
            onAdd={() => undefined}
        />,
    );
}

/** The button with this label, as it was drawn. */
const button = (html: string, label: string) =>
    html.match(new RegExp(`<button[^>]*aria-label="${label}"[^>]*>`))?.[0] ??
    '';

describe('student records', () => {
    test('a student is listed even when their class is not one of the class cards', async () => {
        const html = await list([
            student({ class: { id: 99, name: 'Class of another branch' } }),
        ]);

        expect(html).toContain('Bilal');
        expect(html).toContain('Class of another branch');
    });

    test('a student who is not active, or is archived, cannot be ticked for promotion', async () => {
        const box = (html: string) =>
            html.match(/<input[^>]*aria-label="Select Bilal"[^>]*>/)?.[0] ?? '';

        expect(box(await list([student()]))).not.toContain('disabled=""');
        expect(box(await list([student({ status: 'graduated' })]))).toContain(
            'disabled=""',
        );
        expect(
            box(await list([student({ deleted_at: '2026-12-25' })])),
        ).toContain('disabled=""');
    });

    test('someone who may only read gets no edit link and no tick boxes', async () => {
        const html = await list([student()], { canManage: false });

        expect(html).toContain('href="/admin/students/7"');
        expect(html).not.toContain('/admin/students/7/edit');
        expect(html).not.toContain('type="checkbox"');
    });

    test('the arrows work in Urdu, and are not repeated among the page numbers', async () => {
        const html = await list([student()], {
            locale: 'ur',
            pages: 3,
            current: 2,
        });
        const previous = i18n.t('students.previousPage');
        const next = i18n.t('students.nextPage');

        expect(button(html, previous)).not.toBe('');
        expect(button(html, previous)).not.toContain('disabled=""');
        expect(button(html, next)).not.toContain('disabled=""');
        expect(html).not.toContain('laquo');

        const last = await list([student()], {
            locale: 'ur',
            pages: 3,
            current: 3,
        });
        expect(button(last, next)).toContain('disabled=""');
    });

    test('the order of the list does not count as a filter', () => {
        expect(isFiltered({ sort: 'name', direction: 'desc' })).toBe(false);
        expect(isFiltered({ search: '', trashed: '0' })).toBe(false);
        expect(isFiltered({ status: 'active' })).toBe(true);
        expect(isFiltered({ trashed: '1' })).toBe(true);
    });
});
