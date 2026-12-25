import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { restore } from '@/actions/App/Http/Controllers/Admin/StudentController';
import { show } from '@/actions/App/Http/Controllers/Admin/StudentProfileController';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { MobileSearchBar } from '@/components/mobile/MobileSearchBar';
import { MobileStudentCard } from '@/components/mobile/MobileStudentCard';
import { StudentAvatar } from '@/components/students/student-identity';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export interface MobileStudentRow {
    id: number;
    name: string;
    roll_number: string | null;
    status: string;
    photo_url: string | null;
    class: { id: number; name: string } | null;
}

type Props = {
    students: { data: MobileStudentRow[]; current_page: number; last_page: number };
    filters: { search?: string; status?: string; class_id?: string; trashed?: string };
    overview: { total_students: number; active_students: number };
    canManage: boolean;
    canArchive: boolean;
};

const LIST_URL = '/admin/students';

export function MobileStudents({ students, filters, overview, canManage, canArchive }: Props) {
    const { t, n } = useI18n();
    const [search, setSearch] = useState(filters.search ?? '');
    const [items, setItems] = useState(students.data);
    const [loadingMore, setLoadingMore] = useState(false);
    const firstRun = useRef(true);
    const archived = filters.trashed === '1';
    const selectedTab = archived ? 'archived' : (filters.status ?? '');

    // Page 1 replaces the list (filters changed); later pages are appended.
    useEffect(() => {
        setItems((current) =>
            students.current_page === 1
                ? students.data
                : [...current, ...students.data.filter((row) => !current.some((c) => c.id === row.id))],
        );
        setLoadingMore(false);
    }, [students]);

    function query(overrides: Record<string, string | number | undefined>) {
        const params: Record<string, string | number> = {};
        Object.entries({ ...filters, ...overrides }).forEach(([key, value]) => {
            if (value !== undefined && value !== '') params[key] = value;
        });

        return params;
    }

    // Debounced server-side search.
    useEffect(() => {
        if (firstRun.current) {
            firstRun.current = false;

            return;
        }
        const timer = setTimeout(() => {
            router.get(LIST_URL, query({ search: search || undefined, page: undefined }), {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['students', 'filters'],
            });
        }, 350);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    function selectTab(next: string) {
        const filter = next === 'archived' ? { status: undefined, trashed: '1' } : { status: next || undefined, trashed: undefined };
        router.get(LIST_URL, query({ ...filter, page: undefined }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['students', 'filters'],
        });
    }

    function loadMore() {
        setLoadingMore(true);
        router.get(LIST_URL, query({ page: students.current_page + 1 }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['students'],
            onError: () => setLoadingMore(false),
        });
    }

    const tabs = [
        { value: '', label: `${t('mobile.all')} (${n(overview.total_students)})` },
        { value: 'active', label: `${t('mobile.active')} (${n(overview.active_students)})` },
        { value: 'inactive', label: t('mobile.inactive') },
        ...(canArchive ? [{ value: 'archived', label: t('mobile.archived') }] : []),
    ];

    return (
        <>
            <Head title={t('mobile.students')} />
            <MobilePageHeader
                title={t('mobile.students')}
                action={
                    canManage ? (
                        <Link
                            href="/admin/admission"
                            aria-label={t('mobile.addStudent')}
                            className="flex size-9 items-center justify-center rounded-full bg-white/15"
                        >
                            <Plus className="size-5" aria-hidden />
                        </Link>
                    ) : undefined
                }
            />
            <div className="space-y-3 p-4">
                <MobileSearchBar
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder={t('mobile.searchStudents')}
                />
                <div className="flex gap-2 overflow-x-auto pb-1" role="tablist">
                    {tabs.map((tab) => (
                        <button
                            key={tab.value}
                            type="button"
                            role="tab"
                            aria-selected={selectedTab === tab.value}
                            onClick={() => selectTab(tab.value)}
                            className={cn(
                                'shrink-0 rounded-xl px-4 py-2 text-sm font-semibold',
                                selectedTab === tab.value
                                    ? 'bg-plum text-white'
                                    : 'border border-border bg-card text-foreground-secondary',
                            )}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {items.length === 0 ? (
                    <p className="rounded-xl bg-card p-6 text-center text-sm text-foreground-tertiary shadow-sm">
                        {t('mobile.noStudents')}
                    </p>
                ) : (
                    <div className="space-y-2.5">
                        {items.map((student) =>
                            // An archived record has no profile page; it can only be restored.
                            archived ? (
                                <div key={student.id} className="flex items-center gap-3 rounded-2xl bg-card p-3 shadow-sm">
                                    <StudentAvatar name={student.name} photo={student.photo_url} className="size-12" />
                                    <div className="min-w-0 flex-1 text-sm">
                                        <p className="truncate font-bold">{student.name}</p>
                                        {student.class && (
                                            <p className="truncate text-xs text-foreground-tertiary">
                                                {t('mobile.class')}: {student.class.name}
                                            </p>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => router.post(restore.url({ student: student.id }), {}, { preserveScroll: true })}
                                        className="h-11 shrink-0 rounded-xl bg-plum px-4 text-sm font-semibold text-white"
                                    >
                                        {t('mobile.restore')}
                                    </button>
                                </div>
                            ) : (
                                <MobileStudentCard
                                    key={student.id}
                                    href={show.url({ student: student.id })}
                                    name={student.name}
                                    className={student.class?.name}
                                    roll={student.roll_number}
                                    photo={student.photo_url}
                                    status={student.status}
                                />
                            ),
                        )}
                    </div>
                )}

                {students.current_page < students.last_page && (
                    <button
                        type="button"
                        onClick={loadMore}
                        disabled={loadingMore}
                        className="h-11 w-full rounded-xl border border-plum text-sm font-semibold text-plum disabled:opacity-60"
                    >
                        {loadingMore ? t('mobile.saving') : t('mobile.loadMore')}
                    </button>
                )}
            </div>
        </>
    );
}
