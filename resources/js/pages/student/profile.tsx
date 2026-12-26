import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ClipboardCheck,
    IdCard,
    KeyRound,
    UserRound,
} from 'lucide-react';
import type { CardPerson } from '@/components/id-cards/card-text';
import { PhotoEditor } from '@/components/profile/photo-editor';
import {
    AccountView,
    CardView,
    DetailsView,
    type ClassSoFar,
    type Guardian,
    type School,
    type StudentRecord,
} from '@/components/student/profile-views';
import { useRefresh } from '@/hooks/use-refresh';
import { useStudentShell } from '@/layouts/student-layout';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';
import { dashboard, idCard, profile } from '@/routes/student';
import { destroy, store } from '@/routes/student/profile/photo';

type Props = {
    view: 'details' | 'card' | 'account';
    student: StudentRecord;
    guardians: Guardian[];
    classes: ClassSoFar[];
    card: CardPerson | null;
    school: School;
};

const VIEWS = [
    {
        key: 'details',
        label: 'myProfile.details',
        icon: UserRound,
        href: profile.url(),
    },
    {
        key: 'card',
        label: 'myProfile.card',
        icon: IdCard,
        href: idCard.url(),
    },
    {
        key: 'account',
        label: 'myProfile.account',
        icon: KeyRound,
        href: profile.url({ query: { view: 'account' } }),
    },
] as const;

export default function StudentProfile({
    view,
    student,
    guardians,
    classes,
    card,
    school,
}: Props) {
    const { user } = usePage().props.auth;
    const { t } = useI18n();
    const { t: copy } = useStudentShell();
    const say = useStatusWords();
    useRefresh(60000, ['student', 'guardians', 'classes', 'card'], {
        background: 'pause',
    });
    const place = [student.className, student.sectionName].filter(Boolean);

    return (
        <>
            <Head title={copy.profile} />
            <main className="min-h-[calc(100svh-64px)] w-full bg-(--page) p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex w-full max-w-7xl flex-col gap-5">
                    <header className="flex flex-col gap-5 rounded-2xl bg-linear-to-br from-violet-700 via-violet-600 to-indigo-600 p-5 text-white shadow-md sm:flex-row sm:items-center sm:justify-between sm:p-7">
                        <div className="flex min-w-0 items-center gap-4 sm:gap-6">
                            <PhotoEditor
                                name={user.name}
                                src={student.photo}
                                canRemove={Boolean(user.avatar)}
                                uploadUrl={store.url()}
                                removeUrl={destroy.url()}
                            />
                            <div className="min-w-0">
                                <p className="text-sm font-medium text-violet-100">
                                    {copy.profile}
                                </p>
                                <h1 className="text-xl font-bold break-words sm:text-2xl">
                                    <bdi>{student.name}</bdi>
                                </h1>
                                {place.length > 0 && (
                                    <p className="mt-0.5 text-sm text-violet-100">
                                        <bdi>{place.join(' · ')}</bdi>
                                    </p>
                                )}
                                <div className="mt-2 flex flex-wrap gap-2 text-xs font-semibold">
                                    <span className="rounded-full bg-white/20 px-2.5 py-1">
                                        {say(student.status)}
                                    </span>
                                    {student.rollNumber && (
                                        <span className="rounded-full bg-white/10 px-2.5 py-1">
                                            {t('mobile.rollNo')}{' '}
                                            <bdi>{student.rollNumber}</bdi>
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>
                        <Link
                            href={dashboard()}
                            className="hidden h-10 w-fit shrink-0 items-center gap-2 rounded-lg border border-white/25 bg-white/10 px-4 text-sm font-semibold transition hover:bg-white/20 sm:inline-flex"
                        >
                            <ArrowLeft
                                className="size-4 rtl:rotate-180"
                                aria-hidden
                            />
                            {copy.backToDashboard}
                        </Link>
                    </header>

                    {student.status === 'pending_admission' && (
                        <p className="flex items-start gap-3 rounded-xl border border-warning-border bg-warning-soft p-4 text-sm text-warning-ink">
                            <ClipboardCheck
                                className="mt-0.5 size-5 shrink-0"
                                aria-hidden
                            />
                            {t('myProfile.pendingText')}
                        </p>
                    )}

                    <nav
                        aria-label={t('myProfile.views')}
                        className="grid grid-cols-3 gap-1 rounded-xl border border-(--student-border) bg-(--student-card) p-1 sm:max-w-xl"
                    >
                        {VIEWS.map(({ key, label, icon: Icon, href }) => (
                            <Link
                                key={key}
                                href={href}
                                preserveScroll
                                aria-current={view === key ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-12 flex-col items-center justify-center gap-1 rounded-lg px-2 py-1.5 text-center text-xs font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring sm:min-h-10 sm:flex-row sm:gap-2 sm:text-sm',
                                    view === key
                                        ? 'bg-brand text-white'
                                        : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground',
                                )}
                            >
                                <Icon className="size-4 shrink-0" aria-hidden />
                                {t(label)}
                            </Link>
                        ))}
                    </nav>

                    {view === 'details' && (
                        <DetailsView
                            student={student}
                            guardians={guardians}
                            classes={classes}
                            school={school}
                        />
                    )}
                    {view === 'card' && (
                        <CardView card={card} school={school} />
                    )}
                    {view === 'account' && (
                        // A saved form starts again from what is now saved.
                        <AccountView
                            key={[user.name, user.email, user.phone].join('|')}
                            user={user}
                        />
                    )}
                </div>
            </main>
        </>
    );
}
