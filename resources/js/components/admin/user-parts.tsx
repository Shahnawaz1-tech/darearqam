import { Link, router } from '@inertiajs/react';
import {
    BookOpen,
    BriefcaseBusiness,
    Building2,
    GraduationCap,
    Link2,
    MessageCircle,
    Monitor,
    ShieldCheck,
    UserRound,
    UsersRound,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useQuestion } from '@/components/academics/form';
import { isolate } from '@/components/admissions/isolate';
import { useSave } from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { cardClass } from '@/components/exams/shared';
import { useErrors, useForgetErrors } from '@/components/finance/dialogs';
import { CopyLine } from '@/components/platform/copy-line';
import { StudentAvatar } from '@/components/students/student-identity';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';
import { update } from '@/routes/admin/user-approvals';

/** How an account stands: it waits, works, was turned down, or was stopped. */
export type Standing = 'pending' | 'approved' | 'rejected' | 'suspended';
export const STANDINGS: Standing[] = [
    'pending',
    'approved',
    'rejected',
    'suspended',
];

const TONE: Record<Standing, string> = {
    pending: 'bg-warning-soft text-warning-ink',
    approved: 'bg-success-soft text-success-ink',
    rejected: 'bg-danger-soft text-danger-ink',
    suspended: 'bg-muted text-muted-foreground',
};

export function AccountStatus({ status }: { status: string }) {
    const { t } = useI18n();
    const word = useStatusWords();
    const known = STANDINGS.find((standing) => standing === status);

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
                TONE[known ?? 'suspended'],
            )}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current"
            />
            {known ? t(`users.standing.${known}`) : word(status)}
        </span>
    );
}

export const ROLE_ICONS: Record<string, LucideIcon> = {
    student: GraduationCap,
    parent: UsersRound,
    staff: BookOpen,
    member: BriefcaseBusiness,
    accountant: Wallet,
    computer_operator: Monitor,
    branch_admin: Building2,
    admin: ShieldCheck,
    owner: ShieldCheck,
};

export function RoleChip({ role }: { role: string | null }) {
    const word = useStatusWords();
    if (!role) return '—';
    const Icon = ROLE_ICONS[role] ?? UserRound;

    return (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-brand/10 px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-brand-ink">
            <Icon aria-hidden="true" className="size-3.5" />
            {word(role)}
        </span>
    );
}

/** A photo or initials, the name, and what belongs under it. */
export function Identity({
    name,
    avatar,
    beside,
    children,
}: {
    /** The name as text, or as a link to the person. */
    name: { text: string; href?: string };
    avatar: string | null;
    /** Small marks that stand next to the name. */
    beside?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex min-w-0 items-start gap-3">
            <StudentAvatar
                name={name.text}
                photo={avatar}
                className="size-10 shrink-0"
            />
            <div className="min-w-0 flex-1">
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold">
                    {name.href ? (
                        <Link
                            href={name.href}
                            className="min-w-0 rounded break-words underline-offset-4 hover:text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            <bdi>{name.text}</bdi>
                        </Link>
                    ) : (
                        <bdi className="min-w-0 break-words">{name.text}</bdi>
                    )}
                    {beside}
                </p>
                {children}
            </div>
        </div>
    );
}

/**
 * Parts of a list, each with how many are in it and an address of its own. On a
 * phone they stand in one row that moves sideways, so the list stays in view.
 */
export function CountTabs({
    label,
    items,
}: {
    label: string;
    items: {
        key: string;
        label: string;
        count: number;
        href: string;
        active: boolean;
    }[];
}) {
    const { n } = useI18n();

    return (
        <nav
            aria-label={label}
            className="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto px-4 py-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0"
        >
            {items.map((item) => (
                <Link
                    key={item.key}
                    href={item.href}
                    preserveScroll
                    aria-current={item.active ? 'page' : undefined}
                    className={`inline-flex min-h-10 shrink-0 items-center gap-2 rounded-full border px-3.5 text-sm font-medium whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring/40 ${item.active ? 'border-brand bg-brand text-white' : 'border-border bg-card hover:bg-subtle'}`}
                >
                    {item.label}
                    <span
                        className={`rounded-full px-1.5 text-xs tabular-nums ${item.active ? 'bg-white/20' : 'bg-subtle'}`}
                    >
                        {n(item.count)}
                    </span>
                </Link>
            ))}
        </nav>
    );
}

/** What stands in place of an empty list, and what can be done about it. */
export function NobodyHere({
    icon: Icon,
    title,
    text,
    children,
}: {
    icon: LucideIcon;
    title: string;
    text?: string;
    children?: ReactNode;
}) {
    return (
        <div
            className={`${cardClass} flex flex-col items-center gap-1 py-12 text-center sm:py-14`}
        >
            <span className="mb-2 flex size-12 items-center justify-center rounded-full bg-brand/10 text-brand-ink">
                <Icon aria-hidden="true" className="size-6" />
            </span>
            <p className="font-semibold">{title}</p>
            {text && (
                <p className="max-w-md text-sm text-muted-foreground">{text}</p>
            )}
            {children && (
                <div className="mt-4 flex flex-wrap justify-center gap-2">
                    {children}
                </div>
            )}
        </div>
    );
}

/** The address where people ask for an account themselves, ready to be passed on. */
export function RegistrationLink({ link }: { link: string | null }) {
    const { t } = useI18n();
    const [open, setOpen] = useState(false);
    if (link === null) return null;

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <Link2 aria-hidden="true" />
                {t('users.linkButton')}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('users.linkButton')}</DialogTitle>
                        <DialogDescription>
                            {t('users.linkText')}
                        </DialogDescription>
                    </DialogHeader>
                    <CopyLine label={t('users.linkLabel')} value={link} />
                    <Button asChild variant="outline">
                        <a
                            href={`https://wa.me/?text=${encodeURIComponent(t('users.linkMessage', { link }))}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            title={t('whatsapp.hint')}
                        >
                            <MessageCircle aria-hidden="true" />
                            {t('users.linkWhatsApp')}
                        </a>
                    </Button>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** “2 days ago”, by the calendar. After a month the date says more. */
export function useSince() {
    const { locale } = useI18n();

    return (value: string): string | null => {
        const day = (time: Date) =>
            Date.UTC(time.getFullYear(), time.getMonth(), time.getDate());
        const days = Math.round(
            (day(new Date(value)) - day(new Date())) / 86_400_000,
        );
        if (days < -30) return null;

        return new Intl.RelativeTimeFormat(
            locale === 'en' ? 'en-PK' : `${locale}-PK-u-nu-latn`,
            { numeric: 'auto' },
        ).format(Math.min(days, 0), 'day');
    };
}

type Person = { id: number; name: string; role?: string | null };

/** Answers somebody who registered. Each answer is asked about once, and a refusal needs a reason. */
export function useReview() {
    const { t } = useI18n();
    const word = useStatusWords();
    const { ask, dialog } = useQuestion();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const [refusing, setRefusing] = useState<{
        person: Person;
        action: 'reject' | 'suspend';
    } | null>(null);
    const close = () => {
        forgetErrors();
        setRefusing(null);
    };

    return {
        approve: (person: Person) =>
            ask({
                title: t('users.approve', { name: isolate(person.name) }),
                // What they may see depends on it, so it is said before the answer.
                text: person.role
                    ? t('users.approveAs', { role: isolate(word(person.role)) })
                    : t('users.approveText'),
                action: t('leave.approve'),
                url: update.url(person.id),
                method: 'patch',
                data: { action: 'approve' },
            }),
        reactivate: (person: Person) =>
            ask({
                title: t('userApprovalDetail.reactivate'),
                text: t('users.reactivateText', { name: isolate(person.name) }),
                action: t('userApprovalDetail.reactivate'),
                url: update.url(person.id),
                method: 'patch',
                data: { action: 'reactivate' },
            }),
        reject: (person: Person) => setRefusing({ person, action: 'reject' }),
        suspend: (person: Person) => setRefusing({ person, action: 'suspend' }),
        dialogs: (
            <>
                {dialog}
                {refusing && (
                    <ReasonDialog
                        open
                        title={t(
                            refusing.action === 'reject'
                                ? 'users.rejectTitle'
                                : 'users.suspendTitle',
                            { name: isolate(refusing.person.name) },
                        )}
                        description={t(
                            refusing.action === 'reject'
                                ? 'users.rejectText'
                                : 'users.suspendText',
                        )}
                        confirmLabel={t(
                            refusing.action === 'reject'
                                ? 'common.reject'
                                : 'platform.action.suspend',
                        )}
                        error={errors.reason ?? errors.action ?? errors.refused}
                        processing={processing}
                        onClose={close}
                        onConfirm={(reason) =>
                            router.patch(
                                update.url(refusing.person.id),
                                { action: refusing.action, reason },
                                options(close),
                            )
                        }
                    />
                )}
            </>
        ),
    };
}
