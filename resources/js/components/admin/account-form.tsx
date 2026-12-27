import { Link, router } from '@inertiajs/react';
import { Check, Copy, KeyRound, RefreshCw } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { RoleChip, ROLE_ICONS } from '@/components/admin/user-parts';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useClipboard } from '@/hooks/use-clipboard';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { login } from '@/routes';
import { store, update } from '@/routes/admin/users';

/** What an account can be made for, in the order in which a madrasa needs them. */
const ROLES = [
    'student',
    'parent',
    'staff',
    'member',
    'accountant',
    'computer_operator',
] as const;
type Role = (typeof ROLES)[number];

/** A teacher makes accounts for the families only. The server checks it as well. */
const FAMILY: Role[] = ['student', 'parent'];

/** Fields that show their own mistake. Anything else is said above the buttons. */
const FIELDS = ['name', 'email', 'phone', 'role', 'password'];

/** Without letters that look alike: it is read out or written on paper. */
const LETTERS = [
    'ABCDEFGHJKLMNPQRSTUVWXYZ',
    'abcdefghijkmnpqrstuvwxyz',
    '23456789',
    '@#%&*?!',
];

/** One of each kind at least, which is what the strictest rule of the server asks. */
export function makePassword(length = 12): string {
    const random = crypto.getRandomValues(new Uint32Array(length * 2));
    const all = LETTERS.join('');
    const signs = Array.from({ length }, (_, at) => {
        const from = LETTERS[at] ?? all;

        return from[random[at] % from.length];
    });
    for (let at = length - 1; at > 0; at--) {
        const other = random[length + at] % (at + 1);
        [signs[at], signs[other]] = [signs[other], signs[at]];
    }

    return signs.join('');
}

export type EditableUser = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string | null;
    is_privileged: boolean;
    is_self: boolean;
    is_shared: boolean;
};

export type NewLogin = {
    name: string;
    email: string;
    password: string;
    role: string;
};

/** A new account, or the details of one that is there. */
export function AccountForm({
    user,
    everyRole,
    onClose,
    onMade,
}: {
    user: EditableUser | null;
    everyRole: boolean;
    onClose: () => void;
    /** The temporary password is known only now, so it is shown once to be passed on. */
    onMade: (made: NewLogin) => void;
}) {
    const { t } = useI18n();
    const word = useStatusWords();
    const errors = useErrors();
    const forgetErrors = useForgetErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState(() => ({
        name: user?.name ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        role: user?.role ?? '',
        password: user ? '' : makePassword(),
    }));
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const close = () => {
        forgetErrors();
        onClose();
    };
    // Nobody changes their own role, and the one of an admin is not changed here.
    const fixedRole = user !== null && (user.is_privileged || user.is_self);
    const other = Object.entries(errors)
        .filter(([field]) => !FIELDS.includes(field))
        .map(([, message]) => message)
        .join(' ');

    function submit() {
        if (processing) return;
        if (user === null) {
            router.post(
                store.url(),
                { ...form, password_confirmation: form.password },
                options(() => {
                    close();
                    onMade({
                        name: form.name.trim(),
                        email: form.email.trim().toLowerCase(),
                        password: form.password,
                        role: form.role,
                    });
                }),
            );

            return;
        }
        const { name, email, phone, role } = form;
        router.patch(
            update.url(user.id),
            fixedRole ? { name, email, phone } : { name, email, phone, role },
            options(close),
        );
    }

    return (
        <FormDialog
            wide
            title={
                user
                    ? t('common.editName', { name: isolate(user.name) })
                    : t('users.createAUserAccount')
            }
            text={t(
                user
                    ? 'users.updateAccountDetailsForThis'
                    : everyRole
                      ? 'users.formText'
                      : 'users.formTextConfirm',
            )}
            onClose={close}
            onSubmit={submit}
        >
            <div className="grid gap-6">
                {fixedRole ? (
                    <div className="flex flex-wrap items-center gap-2 rounded-xl bg-subtle p-3 text-sm text-muted-foreground">
                        <RoleChip role={user.role} />
                        {t('users.roleFixed')}
                    </div>
                ) : (
                    <RolePicker
                        roles={everyRole ? [...ROLES] : FAMILY}
                        value={form.role}
                        error={errors.role}
                        onChange={(role) => set({ role })}
                    />
                )}
                <Part title={t('users.partPerson')}>
                    <Field
                        label={t('madrasa.fullName')}
                        error={errors.name}
                        hint={
                            user?.is_shared
                                ? t('users.sharedAccount')
                                : undefined
                        }
                        needed
                    >
                        <input
                            className={inputClass}
                            required
                            maxLength={255}
                            autoComplete="off"
                            readOnly={user?.is_shared}
                            aria-invalid={Boolean(errors.name)}
                            value={form.name}
                            onChange={(event) =>
                                set({ name: event.target.value })
                            }
                        />
                    </Field>
                    <Field label={t('mobile.phone')} error={errors.phone}>
                        <input
                            type="tel"
                            dir="ltr"
                            className={inputClass}
                            maxLength={32}
                            autoComplete="off"
                            placeholder="0300-1234567"
                            readOnly={user?.is_shared}
                            aria-invalid={Boolean(errors.phone)}
                            value={form.phone}
                            onChange={(event) =>
                                set({ phone: event.target.value })
                            }
                        />
                    </Field>
                </Part>
                <Part title={t('users.partLogin')}>
                    <Field
                        label={t('common.email')}
                        error={errors.email}
                        hint={t(
                            user
                                ? 'users.emailOwnerOnly'
                                : everyRole
                                  ? 'users.emailHint'
                                  : 'users.emailConfirmHint',
                        )}
                        needed
                    >
                        <input
                            type="email"
                            dir="ltr"
                            className={inputClass}
                            required
                            maxLength={255}
                            autoComplete="off"
                            readOnly={user !== null}
                            aria-invalid={Boolean(errors.email)}
                            value={form.email}
                            onChange={(event) =>
                                set({ email: event.target.value })
                            }
                        />
                    </Field>
                    {user === null && (
                        <Field
                            label={t('users.temporaryPassword')}
                            error={errors.password}
                            hint={t('users.passwordHint')}
                            needed
                        >
                            <span className="flex gap-2">
                                {/* Shown as it is: whoever makes the account has to pass it on. */}
                                <input
                                    type="text"
                                    dir="ltr"
                                    autoComplete="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    className={`${inputClass} font-mono`}
                                    required
                                    aria-invalid={Boolean(errors.password)}
                                    value={form.password}
                                    onChange={(event) =>
                                        set({ password: event.target.value })
                                    }
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="outline"
                                    className="size-10 shrink-0"
                                    aria-label={t('users.newPassword')}
                                    title={t('users.newPassword')}
                                    onClick={() =>
                                        set({ password: makePassword() })
                                    }
                                >
                                    <RefreshCw aria-hidden="true" />
                                </Button>
                            </span>
                        </Field>
                    )}
                </Part>
            </div>
            {/* In view while a long form is filled in on a phone. */}
            <div className="sticky -bottom-6 -mx-6 -mb-6 border-t border-border bg-background px-6 pt-2 pb-4">
                <InputError message={other || undefined} className="mt-1" />
                <FormButtons
                    label={
                        user
                            ? t('platform.site.save')
                            : form.role
                              ? t('users.createFor', { role: word(form.role) })
                              : t('users.createUser')
                    }
                    processing={processing}
                    onCancel={close}
                />
            </div>
        </FormDialog>
    );
}

function Part({ title, children }: { title: string; children: ReactNode }) {
    return (
        <fieldset className="min-w-0">
            <legend className="mb-3 text-sm font-semibold">{title}</legend>
            <div className="grid gap-4 sm:grid-cols-2">{children}</div>
        </fieldset>
    );
}

/** Every kind of account in view, with what it is for. */
function RolePicker({
    roles,
    value,
    error,
    onChange,
}: {
    roles: Role[];
    value: string;
    error?: string;
    onChange: (role: Role) => void;
}) {
    const { t } = useI18n();
    const word = useStatusWords();

    return (
        <fieldset className="min-w-0">
            <legend className="mb-3 text-sm font-semibold">
                {t('users.partRole')}
                <span aria-hidden="true" className="text-destructive">
                    {' *'}
                </span>
            </legend>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3">
                {roles.map((role) => {
                    const Icon = ROLE_ICONS[role];
                    const chosen = role === value;

                    return (
                        <label
                            key={role}
                            className={`relative flex min-w-0 cursor-pointer flex-col gap-1.5 rounded-xl border p-3 transition-colors has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${chosen ? 'border-brand bg-brand/10' : `hover:bg-subtle ${error ? 'border-destructive' : 'border-border'}`}`}
                        >
                            <input
                                type="radio"
                                name="role"
                                required
                                className="absolute inset-0 size-full cursor-pointer opacity-0"
                                checked={chosen}
                                onChange={() => onChange(role)}
                            />
                            <span className="flex items-center gap-2">
                                <span
                                    className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${chosen ? 'bg-brand text-white' : 'bg-brand/10 text-brand-ink'}`}
                                >
                                    <Icon
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </span>
                                <span className="min-w-0 flex-1 text-sm leading-tight font-semibold break-words">
                                    {word(role)}
                                </span>
                                {chosen && (
                                    <Check
                                        aria-hidden="true"
                                        className="size-4 shrink-0 text-brand-ink max-sm:hidden"
                                    />
                                )}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {t(`users.roleHint.${role}`)}
                            </span>
                        </label>
                    );
                })}
            </div>
            <InputError message={error} className="mt-2" />
        </fieldset>
    );
}

/** The login that was just made, to be passed on. It is not kept anywhere. */
export function NewLoginDialog({
    made,
    canManage,
    onClose,
}: {
    made: NewLogin;
    /** Made by the office: it works at once, and the next step is open to them. */
    canManage: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const [copied, copy] = useClipboard();
    const [failed, setFailed] = useState(false);
    const address = window.location.origin + login.url();
    const lines = [
        [t('users.loginPage'), address],
        [t('common.email'), made.email],
        [t('users.temporaryPassword'), made.password],
    ];
    const text = lines.map((line) => line.join(': ')).join('\n');
    const next = !canManage
        ? ({ text: 'users.nextConfirm', href: null } as const)
        : made.role === 'staff'
          ? ({ text: 'users.nextTeacher', href: '/admin/staff' } as const)
          : made.role === 'student' || made.role === 'parent'
            ? ({ text: 'users.nextFamily', href: '/admin/students' } as const)
            : null;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 max-sm:justify-center">
                        <KeyRound
                            aria-hidden="true"
                            className="size-5 text-brand-ink"
                        />
                        {t('logins.title')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('users.passOn', { name: isolate(made.name) })}
                    </DialogDescription>
                </DialogHeader>
                <dl className="divide-y divide-border rounded-xl border border-border px-4 text-sm">
                    {lines.map(([label, value]) => (
                        <div key={label} className="py-2.5">
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="font-medium break-all select-all">
                                <bdi dir="ltr">{value}</bdi>
                            </dd>
                        </div>
                    ))}
                </dl>
                {next && (
                    <p className="rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                        {t(next.text)}{' '}
                        {next.href && (
                            <Link
                                href={next.href}
                                className="font-semibold underline underline-offset-4"
                            >
                                {t('users.nextOpen')}
                            </Link>
                        )}
                    </p>
                )}
                {failed && (
                    <p role="alert" className="text-sm text-destructive">
                        {t('users.copyFailed')}
                    </p>
                )}
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('logins.done')}
                    </Button>
                    <Button
                        type="button"
                        onClick={async () => setFailed(!(await copy(text)))}
                    >
                        {copied ? (
                            <Check aria-hidden="true" />
                        ) : (
                            <Copy aria-hidden="true" />
                        )}
                        {t(copied ? 'logins.copied' : 'users.copyLogin')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
