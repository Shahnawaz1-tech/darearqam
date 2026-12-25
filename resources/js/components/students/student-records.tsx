import { Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    Eye,
    KeyRound,
    Loader2,
    MoreHorizontal,
    PlusCircle,
    Search,
    UserPen,
    UserRoundCheck,
    UserRoundX,
    UsersRound,
    X,
} from 'lucide-react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import {
    destroy,
    restore,
} from '@/actions/App/Http/Controllers/Admin/StudentController';
import { show } from '@/actions/App/Http/Controllers/Admin/StudentProfileController';
import { useQuestion } from '@/components/academics/form';
import type {
    AcademicSessionOption,
    BranchOption,
    ClassOption,
    SectionOption,
} from '@/components/admin/admission-form-data';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    StudentAvatar,
    StudentStatus,
} from '@/components/students/student-identity';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { EmptyState } from '@/components/ui/empty-state';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';

type LoginState = { email: string; active: boolean } | null;

export type StudentRow = {
    id: number;
    name: string;
    father_name: string | null;
    admission_number: string | null;
    roll_number: string | null;
    status: string;
    class: { id: number; name: string } | null;
    section: string | null;
    admitted_at: string | null;
    deleted_at: string | null;
    photo_url: string | null;
    student_login: LoginState;
    parent_login: LoginState;
};

export type PaginatedStudents = {
    data: StudentRow[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: { url: string | null; label: string; active: boolean }[];
};

type SortColumn = 'name' | 'admission_number' | 'admission_date';

export type StudentFilters = {
    search?: string;
    class_id?: string;
    section_id?: string;
    academic_session_id?: string;
    branch_id?: string;
    status?: string;
    gender?: string;
    academic_year?: string;
    admission_date_from?: string;
    admission_date_to?: string;
    hifz?: string;
    trashed?: string;
    sort?: string;
    direction?: string;
};

const STATUSES = [
    'active',
    'pending_admission',
    'inactive',
    'suspended',
    'transferred',
    'graduated',
    'dropped',
    'withdrawn',
];

/** The order is not a filter: choosing one hides nobody. */
export const isFiltered = ({
    sort: _sort,
    direction: _direction,
    trashed,
    ...rest
}: StudentFilters) =>
    trashed === '1' || Object.values(rest).some((value) => Boolean(value));

/** Only an active student can be promoted, and only one that is not archived. */
const canSelect = (student: StudentRow) =>
    student.status === 'active' && !student.deleted_at;

export function StudentRecords({
    students,
    filters,
    classes,
    sections,
    sessions,
    branches,
    loading,
    selected,
    canManage,
    canArchive,
    onFilter,
    onClear,
    onSelect,
    onPromote,
    onAdd,
}: {
    students: PaginatedStudents;
    filters: StudentFilters;
    classes: ClassOption[];
    sections: SectionOption[];
    sessions: AcademicSessionOption[];
    branches: BranchOption[];
    loading: boolean;
    selected: number[];
    canManage: boolean;
    canArchive: boolean;
    onFilter: (change: StudentFilters) => void;
    onClear: () => void;
    onSelect: (ids: number[]) => void;
    onPromote: () => void;
    onAdd: () => void;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const top = useRef<HTMLElement>(null);
    const rows = students.data;
    const selectable = rows.filter(canSelect).map((student) => student.id);
    const selectedHere = selectable.filter((id) => selected.includes(id));
    const allHere =
        selectable.length > 0 && selectedHere.length === selectable.length;
    const filtered = isFiltered(filters);

    const toggle = (id: number) =>
        onSelect(
            selected.includes(id)
                ? selected.filter((other) => other !== id)
                : [...selected, id],
        );
    const toggleAll = () =>
        onSelect(
            allHere
                ? selected.filter((id) => !selectable.includes(id))
                : [...new Set([...selected, ...selectable])],
        );

    const askArchive = (student: StudentRow) => {
        // Whoever is about to leave the list is not to be promoted either.
        onSelect(selected.filter((id) => id !== student.id));
        ask({
            title: t('students.archive', { name: student.name }),
            text: t('students.archiveStudentYouCanRestore', {
                name: student.name,
            }),
            action: t('students.archiveStudent'),
            url: destroy.url({ student: student.id }),
            method: 'delete',
            destructive: true,
        });
    };
    const askRestore = (student: StudentRow) =>
        ask({
            title: t('mobile.restore'),
            text: t('students.restoreStudent', { name: student.name }),
            action: t('mobile.restore'),
            url: restore.url({ student: student.id }),
        });
    const askLogin = (
        student: StudentRow,
        account: 'student' | 'parent',
        action: 'enable' | 'disable' | 'reset',
    ) => {
        const text = {
            reset: {
                student: 'students.confirmResetStudent',
                parent: 'students.confirmResetParent',
            },
            disable: {
                student: 'students.confirmDisableStudent',
                parent: 'students.confirmDisableParent',
            },
            enable: {
                student: 'students.confirmEnableStudent',
                parent: 'students.confirmEnableParent',
            },
        } as const;
        const button = {
            reset: 'students.emailPasswordLink',
            disable: 'students.disableLogin',
            enable: 'students.enableLogin',
        } as const;

        ask({
            title: student.name,
            text: t(text[action][account]),
            action: t(button[action]),
            url: `/admin/students/${student.id}/account`,
            data: { account, action },
            destructive: action === 'disable',
        });
    };

    return (
        <section
            ref={top}
            aria-labelledby="student-records"
            className="@container min-w-0 scroll-mt-20 rounded-2xl border border-border bg-card shadow-sm"
        >
            <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 pt-4 sm:px-5">
                <div>
                    <h2
                        id="student-records"
                        className="text-base font-semibold text-brand-ink"
                    >
                        {t('site.feature.students.title')}
                    </h2>
                    <p
                        role="status"
                        className="flex items-center gap-1.5 text-sm text-muted-foreground"
                    >
                        {loading ? (
                            <>
                                <Loader2
                                    aria-hidden="true"
                                    className="size-3.5 animate-spin"
                                />
                                {t('common.loading')}
                            </>
                        ) : students.total === 0 ? (
                            t('dash.noStudents')
                        ) : (
                            t('students.showingRange', {
                                from: n(students.from ?? 0),
                                to: n(students.to ?? 0),
                                total: n(students.total),
                            })
                        )}
                    </p>
                </div>
                {canArchive && (
                    <label className="flex h-9 cursor-pointer items-center gap-2 rounded-lg px-2 text-sm font-medium text-foreground-secondary hover:bg-muted">
                        <input
                            type="checkbox"
                            className="size-4 accent-brand"
                            checked={filters.trashed === '1'}
                            onChange={(event) =>
                                onFilter({
                                    trashed: event.target.checked ? '1' : '0',
                                })
                            }
                        />
                        {t('students.showArchived')}
                    </label>
                )}
            </header>

            <Toolbar
                filters={filters}
                filtered={filtered}
                classes={classes}
                sections={sections}
                sessions={sessions}
                branches={branches}
                onFilter={onFilter}
                onClear={onClear}
            />

            {canManage && selected.length > 0 && (
                <div className="flex flex-wrap items-center gap-2 border-t border-border bg-iris-soft px-4 py-2.5 sm:px-5">
                    <p
                        role="status"
                        className="me-auto text-sm font-semibold text-iris-ink"
                    >
                        {t('students.selectedCount', {
                            count: n(selected.length),
                        })}
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => onSelect([])}
                    >
                        <X aria-hidden="true" />
                        {t('students.clearSelection')}
                    </Button>
                    <Button type="button" size="sm" onClick={onPromote}>
                        {t('students.promoteSelected', {
                            count: n(selected.length),
                        })}
                    </Button>
                </div>
            )}

            {rows.length === 0 ? (
                <div className="border-t border-border p-4 sm:p-5">
                    <EmptyState
                        icon={UsersRound}
                        title={t('dash.noStudents')}
                        description={t(
                            filtered
                                ? 'students.tryClearingTheActiveFilters'
                                : 'students.addYourFirstStudentTo',
                        )}
                        action={
                            filtered ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClear}
                                >
                                    {t('classes.clearFilters')}
                                </Button>
                            ) : canManage ? (
                                <Button type="button" onClick={onAdd}>
                                    <PlusCircle aria-hidden="true" />
                                    {t('mobile.addStudent')}
                                </Button>
                            ) : undefined
                        }
                    />
                </div>
            ) : (
                <div
                    aria-busy={loading}
                    className={cn(
                        'overflow-x-auto border-t border-border transition-opacity',
                        loading && 'pointer-events-none opacity-60',
                    )}
                >
                    <table className="w-full text-sm">
                        <caption className="sr-only">
                            {t('site.feature.students.title')}
                        </caption>
                        <thead className="border-b border-border bg-muted text-xs font-semibold text-muted-foreground">
                            <tr>
                                {canManage && (
                                    <th scope="col" className="w-12 ps-5">
                                        <input
                                            type="checkbox"
                                            className="block size-4 accent-brand"
                                            ref={(box) => {
                                                if (box)
                                                    box.indeterminate =
                                                        !allHere &&
                                                        selectedHere.length > 0;
                                            }}
                                            checked={allHere}
                                            disabled={selectable.length === 0}
                                            onChange={toggleAll}
                                            aria-label={t(
                                                'students.selectAllHere',
                                            )}
                                            title={t('students.selectAllHere')}
                                        />
                                    </th>
                                )}
                                <SortHead
                                    column="name"
                                    filters={filters}
                                    onSort={onFilter}
                                >
                                    {t('role.student')}
                                </SortHead>
                                <SortHead
                                    column="admission_number"
                                    filters={filters}
                                    onSort={onFilter}
                                    className="hidden @3xl:table-cell"
                                >
                                    {t('dash.admissionNumber')}
                                </SortHead>
                                <Head>{t('dash.class')}</Head>
                                <Head className="hidden @4xl:table-cell">
                                    {t('students.portalAccess')}
                                </Head>
                                <Head>{t('dash.status')}</Head>
                                <SortHead
                                    column="admission_date"
                                    filters={filters}
                                    onSort={onFilter}
                                    className="hidden @5xl:table-cell"
                                >
                                    {t('students.admitted')}
                                </SortHead>
                                <Head className="pe-5 text-end">
                                    {t('dash.actions')}
                                </Head>
                            </tr>
                        </thead>
                        <tbody
                            className={cn(
                                'divide-y divide-border-subtle',
                                // Nastaliq letters of two short lines run into each other.
                                locale === 'ur' && '[&_p]:leading-loose',
                            )}
                        >
                            {rows.map((student) => (
                                <tr
                                    key={student.id}
                                    className={cn(
                                        'transition-colors hover:bg-muted',
                                        selected.includes(student.id) &&
                                            'bg-iris-soft hover:bg-iris-soft',
                                    )}
                                >
                                    {canManage && (
                                        <td className="w-12 ps-5">
                                            <input
                                                type="checkbox"
                                                className="block size-4 accent-brand disabled:opacity-40"
                                                checked={selected.includes(
                                                    student.id,
                                                )}
                                                disabled={!canSelect(student)}
                                                onChange={() =>
                                                    toggle(student.id)
                                                }
                                                aria-label={t(
                                                    'students.select',
                                                    { name: student.name },
                                                )}
                                                title={
                                                    canSelect(student)
                                                        ? undefined
                                                        : t(
                                                              'students.onlyActiveSelectable',
                                                          )
                                                }
                                            />
                                        </td>
                                    )}
                                    <td className="px-3 py-3 @5xl:px-4">
                                        <Identity student={student} />
                                    </td>
                                    <td className="hidden px-3 py-3 whitespace-nowrap @3xl:table-cell @5xl:px-4">
                                        <Numbers student={student} />
                                    </td>
                                    <td className="px-3 py-3 @5xl:px-4">
                                        {student.class ? (
                                            <p className="font-medium text-foreground">
                                                <bdi>{student.class.name}</bdi>
                                            </p>
                                        ) : (
                                            <p className="text-muted-foreground">
                                                {t('students.noClassAssigned')}
                                            </p>
                                        )}
                                        {student.section && (
                                            <p className="text-xs text-muted-foreground">
                                                {t('dash.section')}:{' '}
                                                <bdi>{student.section}</bdi>
                                            </p>
                                        )}
                                    </td>
                                    <td className="hidden px-3 py-3 @4xl:table-cell @5xl:px-4">
                                        <div className="space-y-1">
                                            <Login
                                                who={t('role.student')}
                                                login={student.student_login}
                                            />
                                            <Login
                                                who={t('role.parent')}
                                                login={student.parent_login}
                                            />
                                        </div>
                                    </td>
                                    <td className="px-3 py-3 @5xl:px-4">
                                        <StudentStatus
                                            status={student.status}
                                        />
                                    </td>
                                    <td className="hidden px-4 py-3 whitespace-nowrap text-foreground-secondary @5xl:table-cell">
                                        {formatDate(
                                            student.admitted_at,
                                            locale,
                                        )}
                                    </td>
                                    <td className="py-3 ps-3 pe-5">
                                        <div className="flex items-center justify-end gap-1.5">
                                            <Actions
                                                student={student}
                                                canManage={canManage}
                                                canArchive={canArchive}
                                                onArchive={askArchive}
                                                onRestore={askRestore}
                                                onLogin={askLogin}
                                            />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {students.last_page > 1 && (
                <Pages
                    students={students}
                    onDone={() =>
                        top.current?.scrollIntoView({ block: 'start' })
                    }
                />
            )}
            {dialog}
        </section>
    );
}

function Toolbar({
    filters,
    filtered,
    classes,
    sections,
    sessions,
    branches,
    onFilter,
    onClear,
}: {
    filters: StudentFilters;
    filtered: boolean;
    classes: ClassOption[];
    sections: SectionOption[];
    sessions: AcademicSessionOption[];
    branches: BranchOption[];
    onFilter: (change: StudentFilters) => void;
    onClear: () => void;
}) {
    const { t } = useI18n();
    const word = useStatusWords();
    const [words, setWords] = useState(filters.search ?? '');
    // Words that are typed but not sent yet count as soon as a list is used.
    const apply = (change: StudentFilters) =>
        onFilter({ search: words.trim(), ...change });
    const inactive = (active: boolean) =>
        active ? '' : t('common.inactiveInBrackets');

    return (
        <form
            role="search"
            aria-label={t('site.feature.students.title')}
            className="flex flex-wrap items-center gap-2 px-4 py-4 sm:px-5"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                apply({});
            }}
        >
            <div className="flex w-full min-w-0 gap-2 @5xl:w-auto @5xl:flex-1">
                <div className="relative min-w-0 flex-1">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-foreground-faint"
                    />
                    <input
                        type="search"
                        maxLength={100}
                        value={words}
                        onChange={(event) => setWords(event.target.value)}
                        placeholder={t('students.searchNameRollNoOr')}
                        aria-label={t('students.searchNameRollNoOr')}
                        className={cn(inputClass, 'ps-9')}
                    />
                </div>
                <Button type="submit" className="h-10">
                    {t('scanner.search')}
                </Button>
            </div>
            <Choice
                label={t('attendance.page.filterClass')}
                all={t('students.allClasses')}
                value={filters.class_id}
                options={classes.map((item) => ({
                    value: item.id,
                    label: item.name + inactive(item.is_active),
                }))}
                onChange={(class_id) => apply({ class_id })}
            />
            <Choice
                label={t('attendance.page.filterSection')}
                all={t('students.allSections')}
                value={filters.section_id}
                options={sections
                    .filter(
                        (item) =>
                            !filters.class_id ||
                            String(item.class_id) === filters.class_id,
                    )
                    .map((item) => ({ value: item.id, label: item.name }))}
                onChange={(section_id) => apply({ section_id })}
            />
            <Choice
                label={t('sections.filterByAcademicSession')}
                all={t('students.allSessions')}
                value={filters.academic_session_id}
                options={sessions.map((item) => ({
                    value: item.id,
                    label: item.name,
                }))}
                onChange={(academic_session_id) =>
                    apply({ academic_session_id })
                }
            />
            <Choice
                label={t('dash.branchFilter')}
                all={t('students.allBranches')}
                value={filters.branch_id}
                options={branches.map((item) => ({
                    value: item.id,
                    label: item.name,
                }))}
                onChange={(branch_id) => apply({ branch_id })}
            />
            <Choice
                label={t('common.filterByStatus')}
                all={t('students.allStatuses')}
                value={filters.status}
                options={STATUSES.map((status) => ({
                    value: status,
                    label: word(status),
                }))}
                onChange={(status) => apply({ status })}
            />
            {filtered && (
                <Button
                    type="button"
                    variant="ghost"
                    className="h-10"
                    onClick={() => {
                        setWords('');
                        onClear();
                    }}
                >
                    <X aria-hidden="true" />
                    {t('classes.clearFilters')}
                </Button>
            )}
        </form>
    );
}

/** One list to narrow by. It is coloured while it is hiding somebody. */
function Choice({
    label,
    all,
    value = '',
    options,
    onChange,
}: {
    label: string;
    all: string;
    value?: string;
    options: { value: string | number; label: string }[];
    onChange: (value: string) => void;
}) {
    return (
        <select
            aria-label={label}
            title={label}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            className={cn(
                inputClass,
                'w-auto max-w-52 min-w-32 flex-1 cursor-pointer @5xl:flex-none',
                value && 'border-brand bg-iris-soft font-medium text-iris-ink',
            )}
        >
            <option value="">{all}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}

function Head({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <th
            scope="col"
            className={cn(
                'px-3 py-3 text-start font-semibold whitespace-nowrap @5xl:px-4',
                className,
            )}
        >
            {children}
        </th>
    );
}

function SortHead({
    column,
    filters,
    onSort,
    className,
    children,
}: {
    column: SortColumn;
    filters: StudentFilters;
    onSort: (change: StudentFilters) => void;
    className?: string;
    children: ReactNode;
}) {
    const down = filters.direction === 'desc';
    const current = filters.sort === column;
    const Icon = !current ? ArrowUpDown : down ? ArrowDown : ArrowUp;

    return (
        <th
            scope="col"
            aria-sort={
                current ? (down ? 'descending' : 'ascending') : undefined
            }
            className={cn('px-1 py-1.5 text-start @5xl:px-2', className)}
        >
            <button
                type="button"
                onClick={() =>
                    onSort({
                        sort: column,
                        direction: current && !down ? 'desc' : 'asc',
                    })
                }
                className={cn(
                    'inline-flex items-center gap-1.5 rounded-md px-2 py-1.5 font-semibold whitespace-nowrap hover:bg-subtle hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring',
                    current && 'text-brand-ink',
                )}
            >
                {children}
                <Icon
                    aria-hidden="true"
                    className={cn('size-3.5', !current && 'opacity-50')}
                />
            </button>
        </th>
    );
}

function Identity({ student }: { student: StudentRow }) {
    const { t } = useI18n();

    return (
        <div className="flex min-w-44 items-center gap-3">
            <StudentAvatar name={student.name} photo={student.photo_url} />
            <div className="min-w-0">
                {/* An archived record has no profile page. */}
                {student.deleted_at ? (
                    <p className="font-semibold text-foreground">
                        <bdi>{student.name}</bdi>
                    </p>
                ) : (
                    <Link
                        href={show.url({ student: student.id })}
                        className="font-semibold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <bdi>{student.name}</bdi>
                    </Link>
                )}
                {student.father_name && (
                    <p className="text-xs text-muted-foreground">
                        {t('admission.form.father')}:{' '}
                        <bdi>{student.father_name}</bdi>
                    </p>
                )}
                {/* On a tablet the number has no column of its own. */}
                {student.admission_number && (
                    <p className="text-xs text-muted-foreground tabular-nums @3xl:hidden">
                        <bdi dir="ltr">{student.admission_number}</bdi>
                    </p>
                )}
            </div>
        </div>
    );
}

function Numbers({ student }: { student: StudentRow }) {
    const { t } = useI18n();
    const { admission_number: admission, roll_number: roll } = student;

    return (
        <>
            <p className="font-medium text-foreground tabular-nums">
                <bdi dir="ltr">{admission ?? '—'}</bdi>
            </p>
            {roll && roll !== admission && (
                <p className="text-xs text-muted-foreground">
                    {t('mobile.rollNo')}: <bdi dir="ltr">{roll}</bdi>
                </p>
            )}
        </>
    );
}

function Login({ who, login }: { who: string; login: LoginState }) {
    const { t } = useI18n();
    const [dot, word]: [string, TranslationKey] = !login
        ? ['border border-border-strong', 'students.notCreated']
        : login.active
          ? ['bg-success-ink', 'students.loginActive']
          : ['bg-danger-ink', 'students.loginDisabled'];

    return (
        <p
            title={login?.email}
            className="flex items-center gap-2 text-xs whitespace-nowrap"
        >
            <span
                aria-hidden="true"
                className={cn('size-2 shrink-0 rounded-full', dot)}
            />
            <span className="font-medium text-foreground-secondary">{who}</span>
            <span className="text-muted-foreground">{t(word)}</span>
        </p>
    );
}

function Actions({
    student,
    canManage,
    canArchive,
    onArchive,
    onRestore,
    onLogin,
}: {
    student: StudentRow;
    canManage: boolean;
    canArchive: boolean;
    onArchive: (student: StudentRow) => void;
    onRestore: (student: StudentRow) => void;
    onLogin: (
        student: StudentRow,
        account: 'student' | 'parent',
        action: 'enable' | 'disable' | 'reset',
    ) => void;
}) {
    const { t } = useI18n();

    if (student.deleted_at) {
        return canArchive ? (
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => onRestore(student)}
            >
                <ArchiveRestore aria-hidden="true" />
                {t('mobile.restore')}
            </Button>
        ) : null;
    }

    if (!canManage) {
        return (
            <Button asChild size="sm" variant="outline">
                <Link href={show.url({ student: student.id })}>
                    <Eye aria-hidden="true" />
                    {t('common.view')}
                </Link>
            </Button>
        );
    }

    const logins = [
        ['student', 'students.studentLogin', student.student_login],
        ['parent', 'students.parentLogin', student.parent_login],
    ] as const;

    return (
        <>
            <Button asChild size="sm" variant="outline">
                <Link href={`/admin/students/${student.id}/edit`}>
                    <UserPen aria-hidden="true" />
                    {t('admission.form.edit')}
                </Link>
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={t('students.moreActions', {
                            name: student.name,
                        })}
                        title={t('students.moreActions', {
                            name: student.name,
                        })}
                    >
                        <MoreHorizontal aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-56">
                    <DropdownMenuItem asChild>
                        <Link href={show.url({ student: student.id })}>
                            <Eye aria-hidden="true" />
                            {t('students.viewProfile')}
                        </Link>
                    </DropdownMenuItem>
                    {logins.map(
                        ([account, label, login]) =>
                            login && (
                                <div key={account}>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuLabel className="py-1 text-xs text-muted-foreground">
                                        {t(label)}
                                    </DropdownMenuLabel>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onLogin(student, account, 'reset')
                                        }
                                    >
                                        <KeyRound aria-hidden="true" />
                                        {t('students.emailPasswordLink')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        onSelect={() =>
                                            onLogin(
                                                student,
                                                account,
                                                login.active
                                                    ? 'disable'
                                                    : 'enable',
                                            )
                                        }
                                    >
                                        {login.active ? (
                                            <UserRoundX aria-hidden="true" />
                                        ) : (
                                            <UserRoundCheck aria-hidden="true" />
                                        )}
                                        {t(
                                            login.active
                                                ? 'students.disableLogin'
                                                : 'students.enableLogin',
                                        )}
                                    </DropdownMenuItem>
                                </div>
                            ),
                    )}
                    {canArchive && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                variant="destructive"
                                onSelect={() => onArchive(student)}
                            >
                                <Archive aria-hidden="true" />
                                {t('students.archiveStudent')}
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </>
    );
}

function Pages({
    students,
    onDone,
}: {
    students: PaginatedStudents;
    onDone: () => void;
}) {
    const { t, n } = useI18n();
    const open = (url: string | null) =>
        url &&
        router.get(
            url,
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: onDone,
            },
        );

    return (
        <nav
            aria-label={t('classwork.pages')}
            className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-3 sm:px-5"
        >
            <p className="text-sm text-muted-foreground">
                {t('students.pageOf', {
                    current_page: n(students.current_page),
                    last_page: n(students.last_page),
                })}
            </p>
            <div className="flex flex-wrap items-center gap-1">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={!students.prev_page_url}
                    onClick={() => open(students.prev_page_url)}
                    aria-label={t('students.previousPage')}
                >
                    <ChevronLeft
                        aria-hidden="true"
                        className="rtl:rotate-180"
                    />
                </Button>
                {/* The first and last links are the arrows, worded in the reader's language. */}
                {students.links.slice(1, -1).map((link, index) => (
                    <Button
                        key={index}
                        type="button"
                        size="sm"
                        variant={link.active ? 'default' : 'outline'}
                        disabled={!link.url}
                        aria-current={link.active ? 'page' : undefined}
                        onClick={() => open(link.url)}
                    >
                        {link.label}
                    </Button>
                ))}
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={!students.next_page_url}
                    onClick={() => open(students.next_page_url)}
                    aria-label={t('students.nextPage')}
                >
                    <ChevronRight
                        aria-hidden="true"
                        className="rtl:rotate-180"
                    />
                </Button>
            </div>
        </nav>
    );
}
