import { router } from '@inertiajs/react';
import {
    KeyRound,
    Link2,
    Mail,
    Plus,
    Unlink,
    UserRoundCheck,
    UserRoundX,
} from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { useQuestion } from '@/components/academics/form';
import { cardClass, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import {
    loginQuestion,
    type LoginAction,
} from '@/components/students/login-question';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type Login = {
    name: string;
    email: string;
    state: 'active' | 'disabled' | 'no_access';
};
type Parent = {
    guardianId: number;
    name: string;
    relationship: string;
    login: Login | null;
};
export type Logins = {
    student: Login | null;
    parents: Parent[];
    exactEmailOnly: boolean;
};
type Match = {
    name: string;
    email: string;
    active: boolean;
    linked: 'here' | 'elsewhere' | null;
};
type Target =
    | { type: 'student' }
    | { type: 'parent'; guardianId: number | null; name: string | null };
type Removal = { url: string; login: Login; student: boolean };

/** Shows which logins open this student's pages, and links or removes them. */
export function StudentLogins({
    student,
    logins,
}: {
    student: { id: number; name: string };
    logins: Logins;
}) {
    const { t } = useI18n();
    const { ask, dialog: question } = useQuestion();
    // The content stays while a dialog closes, so it does not blink empty.
    const [dialog, setDialog] = useState<'link' | 'remove' | null>(null);
    const [target, setTarget] = useState<Target | null>(null);
    const [removal, setRemoval] = useState<Removal | null>(null);
    const [formKey, setFormKey] = useState(0);
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);
    const base = `/admin/students/${student.id}/logins`;

    function remove() {
        if (!removal) return;
        router.delete(removal.url, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(Object.values(errors)[0]),
            onSuccess: () => {
                setDialog(null);
                toast.success(t('logins.removed'));
            },
        });
    }

    function askRemoval(next: Removal) {
        setError(undefined);
        setRemoval(next);
        setDialog('remove');
    }

    function openLink(next: Target) {
        setTarget(next);
        setFormKey((key) => key + 1);
        setDialog('link');
    }

    return (
        <section className={`${cardClass} shadow-sm`}>
            <h2 className="flex items-center gap-2 text-base font-semibold text-brand-ink">
                <KeyRound className="size-4.5" aria-hidden />
                {t('studentProfile.logins')}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">
                {t('logins.hint')}
            </p>

            <ul className="mt-4 divide-y divide-border">
                <LoginRow
                    who={t('logins.student')}
                    login={logins.student}
                    onLink={() => openLink({ type: 'student' })}
                    onAccount={(action) =>
                        ask(loginQuestion(t, student, 'student', action))
                    }
                    onRemove={(login) =>
                        askRemoval({
                            url: `${base}/student`,
                            login,
                            student: true,
                        })
                    }
                />
                {logins.parents.map((parent) => (
                    <LoginRow
                        key={parent.guardianId}
                        who={parent.name}
                        detail={parent.relationship}
                        login={parent.login}
                        onLink={() =>
                            openLink({
                                type: 'parent',
                                guardianId: parent.guardianId,
                                name: parent.name,
                            })
                        }
                        onAccount={(action) =>
                            ask(
                                loginQuestion(
                                    t,
                                    student,
                                    'parent',
                                    action,
                                    parent.guardianId,
                                ),
                            )
                        }
                        onRemove={(login) =>
                            askRemoval({
                                url: `${base}/parents/${parent.guardianId}`,
                                login,
                                student: false,
                            })
                        }
                    />
                ))}
            </ul>

            <Button
                type="button"
                variant="outline"
                className="mt-4"
                onClick={() =>
                    openLink({ type: 'parent', guardianId: null, name: null })
                }
            >
                <Plus className="size-4" aria-hidden />
                {t('logins.addParent')}
            </Button>

            <Dialog
                open={dialog === 'link'}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent>
                    {target && (
                        <LinkForm
                            key={formKey}
                            base={base}
                            target={target}
                            exactEmailOnly={logins.exactEmailOnly}
                            onClose={() => setDialog(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={dialog === 'remove'}
                onOpenChange={(open) => !open && setDialog(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('logins.removeTitle')}</DialogTitle>
                        <DialogDescription>
                            {t(
                                removal?.student
                                    ? 'logins.removeStudentText'
                                    : 'logins.removeParentText',
                                { name: removal?.login.name ?? '' },
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <InputError message={error} />
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDialog(null)}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={processing}
                            onClick={remove}
                        >
                            {t('logins.remove')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
            {question}
        </section>
    );
}

function LoginRow({
    who,
    detail,
    login,
    onLink,
    onAccount,
    onRemove,
}: {
    who: string;
    detail?: string;
    login: Login | null;
    onLink: () => void;
    onAccount: (action: LoginAction) => void;
    onRemove: (login: Login) => void;
}) {
    const { t } = useI18n();

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="min-w-0 flex-1 basis-48">
                <p className="font-medium">
                    <bdi>{who}</bdi>
                    {detail && (
                        <span className="ms-2 text-xs font-normal text-muted-foreground">
                            <bdi>{detail}</bdi>
                        </span>
                    )}
                </p>
                {login ? (
                    <p className="text-sm text-muted-foreground">
                        <span className="block">
                            <bdi>{login.name}</bdi>
                        </span>
                        <span className="block break-all">
                            <bdi>{login.email}</bdi>
                        </span>
                        {login.state !== 'active' && (
                            <span className="block text-danger-ink">
                                {t(
                                    login.state === 'disabled'
                                        ? 'logins.disabled'
                                        : 'logins.noAccess',
                                )}
                            </span>
                        )}
                    </p>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        {t('logins.none')}
                    </p>
                )}
            </div>
            {login ? (
                <div className="flex flex-wrap gap-2">
                    {login.state !== 'no_access' && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                aria-label={`${t('students.emailPasswordLink')}: ${who}`}
                                onClick={() => onAccount('reset')}
                            >
                                <Mail className="size-4" aria-hidden />
                                {t('students.emailPasswordLink')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                aria-label={`${t(login.state === 'active' ? 'students.disableLogin' : 'students.enableLogin')}: ${who}`}
                                onClick={() =>
                                    onAccount(
                                        login.state === 'active'
                                            ? 'disable'
                                            : 'enable',
                                    )
                                }
                            >
                                {login.state === 'active' ? (
                                    <UserRoundX
                                        className="size-4"
                                        aria-hidden
                                    />
                                ) : (
                                    <UserRoundCheck
                                        className="size-4"
                                        aria-hidden
                                    />
                                )}
                                {t(
                                    login.state === 'active'
                                        ? 'students.disableLogin'
                                        : 'students.enableLogin',
                                )}
                            </Button>
                        </>
                    )}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        aria-label={`${t('logins.remove')}: ${who}`}
                        onClick={() => onRemove(login)}
                    >
                        <Unlink className="size-4" aria-hidden />
                        {t('logins.remove')}
                    </Button>
                </div>
            ) : (
                <Button
                    type="button"
                    size="sm"
                    aria-label={`${t('logins.link')}: ${who}`}
                    onClick={onLink}
                >
                    <Link2 className="size-4" aria-hidden />
                    {t('logins.link')}
                </Button>
            )}
        </li>
    );
}

function LinkForm({
    base,
    target,
    exactEmailOnly,
    onClose,
}: {
    base: string;
    target: Target;
    exactEmailOnly: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const [search, setSearch] = useState('');
    const [found, setFound] = useState<{ q: string; rows: Match[] } | null>(
        null,
    );
    const [failed, setFailed] = useState(false);
    const [chosen, setChosen] = useState<Match | null>(null);
    const [relationship, setRelationship] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const newParent = target.type === 'parent' && target.guardianId === null;
    const q = search.trim();

    useEffect(() => {
        if (q.length < 2) return;
        const request = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const query = new URLSearchParams({ type: target.type, q });
                const response = await fetch(`${base}?${query}`, {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });
                if (!response.ok) throw new Error(String(response.status));
                const rows = (await response.json()).results as Match[];
                setFound({ q, rows });
                setFailed(false);
            } catch {
                if (!request.signal.aborted) setFailed(true);
            }
        }, 300);

        return () => {
            clearTimeout(timer);
            request.abort();
        };
    }, [base, q, target.type]);

    function save(event: FormEvent) {
        event.preventDefault();
        if (!chosen) return;
        router.post(
            base,
            {
                type: target.type,
                email: chosen.email,
                guardian_id:
                    target.type === 'parent' ? target.guardianId : null,
                relationship: newParent ? relationship.trim() : null,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: setErrors,
                onSuccess: () => {
                    onClose();
                    toast.success(t('logins.linked'));
                },
            },
        );
    }

    const searching = q.length >= 2 && !failed && found?.q !== q;

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    {t(
                        target.type === 'student'
                            ? 'logins.linkStudentTitle'
                            : 'logins.linkParentTitle',
                    )}
                </DialogTitle>
                <DialogDescription>
                    {t(
                        target.type === 'student'
                            ? 'logins.linkStudentText'
                            : 'logins.linkParentText',
                    )}
                </DialogDescription>
            </DialogHeader>
            <form onSubmit={save} className="grid gap-3">
                <label className="grid gap-1 text-sm font-medium">
                    {t(exactEmailOnly ? 'logins.fullEmail' : 'logins.search')}
                    <input
                        className={inputClass}
                        dir="auto"
                        type="search"
                        autoComplete="off"
                        maxLength={150}
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setChosen(null);
                            setErrors({});
                            setFailed(false);
                        }}
                    />
                </label>

                <div aria-live="polite" className="text-sm">
                    {searching && (
                        <p className="text-muted-foreground">
                            {t('common.loading')}
                        </p>
                    )}
                    {failed && (
                        <p className="text-danger-ink">
                            {t('logins.searchFailed')}
                        </p>
                    )}
                    {found?.q === q && found.rows.length === 0 && (
                        <p className="text-muted-foreground">
                            {t('logins.notFound')}
                        </p>
                    )}
                </div>

                {found?.q === q && found.rows.length > 0 && (
                    <ul className="grid max-h-56 gap-2 overflow-y-auto">
                        {found.rows.map((match) => (
                            <li key={match.email}>
                                <button
                                    type="button"
                                    disabled={match.linked !== null}
                                    aria-pressed={chosen?.email === match.email}
                                    onClick={() => setChosen(match)}
                                    className={`w-full rounded-lg border p-3 text-start text-sm disabled:opacity-60 ${chosen?.email === match.email ? 'border-[var(--brand)] bg-[var(--brand-soft)]' : 'border-border hover:bg-subtle'}`}
                                >
                                    <span className="block font-medium">
                                        <bdi>{match.name}</bdi>
                                    </span>
                                    <span className="block break-all text-muted-foreground">
                                        <bdi>{match.email}</bdi>
                                    </span>
                                    {match.linked && (
                                        <span className="block text-muted-foreground">
                                            {t(
                                                match.linked === 'here'
                                                    ? 'logins.alreadyHere'
                                                    : 'logins.alreadyElsewhere',
                                            )}
                                        </span>
                                    )}
                                    {!match.active && (
                                        <span className="block text-danger-ink">
                                            {t('logins.disabled')}
                                        </span>
                                    )}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}

                {newParent && (
                    <label className="grid gap-1 text-sm font-medium">
                        {t('logins.relationship')}
                        <input
                            className={inputClass}
                            dir="auto"
                            required
                            maxLength={50}
                            placeholder={t('logins.relationshipExample')}
                            value={relationship}
                            onChange={(event) =>
                                setRelationship(event.target.value)
                            }
                        />
                    </label>
                )}
                <InputError message={Object.values(errors)[0]} />

                <div className="flex flex-wrap justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" disabled={!chosen || processing}>
                        {t('logins.link')}
                    </Button>
                </div>
            </form>
        </>
    );
}
