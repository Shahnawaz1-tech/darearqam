import { Head, router } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill, Table, useMoneySave } from '@/components/finance/shared';
import { PasswordField } from '@/components/platform/password-field';
import { PlatformPage } from '@/components/platform/shared';
import { TwoFactorNotice } from '@/components/platform/two-factor-notice';
import { useNewLogins } from '@/components/students/use-new-logins';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    destroy,
    link,
    store,
    twoFactor as switchOff,
    update,
} from '@/routes/platform/staff';

type Role = 'billing' | 'support';

type Person = {
    id: number;
    name: string;
    email: string;
    role: Role | 'owner';
    self: boolean;
    active: boolean;
    twoFactor: boolean;
    /** Has not chosen a password yet, so a new link can be made here. */
    waiting: boolean;
};

type Doing = {
    what: 'role' | 'link' | 'twoFactor' | 'remove';
    person: Person;
};

export default function PlatformStaff({
    people,
    roles,
    ready,
}: {
    people: Person[];
    roles: Role[];
    /** The reader's own two-factor sign-in is on. */
    ready: boolean;
}) {
    const { t } = useI18n();
    const newLogins = useNewLogins();
    const [adding, setAdding] = useState(false);
    const [doing, setDoing] = useState<Doing | null>(null);

    return (
        <>
            <Head title={t('platform.staff.title')} />
            <PlatformPage
                title={t('platform.staff.title')}
                description={t('platform.staff.description')}
                action={
                    ready && (
                        <Button onClick={() => setAdding(true)}>
                            <UserPlus aria-hidden="true" />
                            {t('platform.staff.add')}
                        </Button>
                    )
                }
            >
                {!ready && <TwoFactorNotice text={t('platform.staff.first')} />}

                <Table
                    label={t('platform.staff.title')}
                    rows={people}
                    faded={(row) => !row.active}
                    columns={[
                        {
                            label: t('platform.staff.person'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold">
                                        {row.name}
                                    </bdi>{' '}
                                    {row.self && (
                                        <Pill tone="info">
                                            {t('platform.staff.you')}
                                        </Pill>
                                    )}
                                    {!row.active && (
                                        <Pill tone="bad">
                                            {t('platform.staff.blocked')}
                                        </Pill>
                                    )}
                                    <p className="text-xs font-normal break-all text-muted-foreground">
                                        <bdi>{row.email}</bdi>
                                    </p>
                                    {row.waiting && (
                                        <p className="text-xs font-normal text-muted-foreground">
                                            {t('platform.admin.waiting')}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('platform.field.platform_role'),
                            cell: (row) => t(`platform.role.${row.role}`),
                        },
                        {
                            label: t('twoFactor.title'),
                            cell: (row) => (
                                <Pill tone={row.twoFactor ? 'good' : 'wait'}>
                                    {t(
                                        row.twoFactor
                                            ? 'twoFactor.on'
                                            : 'twoFactor.off',
                                    )}
                                </Pill>
                            ),
                        },
                    ]}
                    actions={(row) => {
                        if (row.role === 'owner' || !ready) return null;
                        const button = (
                            what: Doing['what'],
                            label: TranslationKey,
                        ) => (
                            <Button
                                size="sm"
                                variant="outline"
                                className={
                                    what === 'remove'
                                        ? 'text-danger-ink hover:text-danger-ink'
                                        : ''
                                }
                                onClick={() => setDoing({ what, person: row })}
                            >
                                {t(label)}
                            </Button>
                        );

                        return (
                            <>
                                {row.waiting &&
                                    button('link', 'platform.admin.newLink')}
                                {button('role', 'platform.staff.changeRole')}
                                {row.twoFactor &&
                                    button(
                                        'twoFactor',
                                        'platform.staff.resetTwoFactor',
                                    )}
                                {button('remove', 'platform.staff.remove')}
                            </>
                        );
                    }}
                />

                <p className="text-sm text-muted-foreground">
                    {t('platform.staff.ownerHint')}
                </p>
            </PlatformPage>

            {newLogins}
            {adding && (
                <AddPerson roles={roles} onClose={() => setAdding(false)} />
            )}
            {doing?.what === 'role' && (
                <ChangeRole
                    person={doing.person}
                    roles={roles}
                    onClose={() => setDoing(null)}
                />
            )}
            {doing && doing.what !== 'role' && (
                <ConfirmStep
                    what={doing.what}
                    person={doing.person}
                    onClose={() => setDoing(null)}
                />
            )}
        </>
    );
}

function RoleChoice({
    value,
    roles,
    error,
    onChange,
}: {
    value: Role;
    roles: Role[];
    error?: string;
    onChange: (role: Role) => void;
}) {
    const { t } = useI18n();

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-1.5 text-sm font-medium">
                {t('platform.field.platform_role')}
            </legend>
            {roles.map((role) => (
                <label
                    key={role}
                    className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm has-focus-visible:ring-2 has-focus-visible:ring-ring ${value === role ? 'border-primary bg-primary/5' : 'border-border'}`}
                >
                    <input
                        type="radio"
                        name="role"
                        className="mt-0.5 size-4 accent-primary"
                        checked={value === role}
                        onChange={() => onChange(role)}
                    />
                    <span>
                        <span className="font-medium">
                            {t(`platform.role.${role}`)}
                        </span>
                        <span className="mt-0.5 block text-xs text-muted-foreground">
                            {t(`platform.role.${role}Hint`)}
                        </span>
                    </span>
                </label>
            ))}
            {error && <p className="text-sm text-danger-ink">{error}</p>}
        </fieldset>
    );
}

function AddPerson({ roles, onClose }: { roles: Role[]; onClose: () => void }) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        name: '',
        email: '',
        role: roles[0],
        password: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('platform.staff.add')}
            text={t('platform.staff.addText')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <Field label={t('platform.admin.name')} needed error={errors.name}>
                <input
                    required
                    dir="auto"
                    maxLength={255}
                    autoComplete="off"
                    className={inputClass}
                    value={form.name}
                    onChange={(event) => set({ name: event.target.value })}
                />
            </Field>
            <Field
                label={t('auth.email')}
                hint={t('platform.staff.emailHint')}
                needed
                error={errors.email}
            >
                <input
                    type="email"
                    required
                    dir="ltr"
                    maxLength={255}
                    autoComplete="off"
                    className={`${inputClass} text-start`}
                    value={form.email}
                    onChange={(event) => set({ email: event.target.value })}
                />
            </Field>
            <RoleChoice
                value={form.role}
                roles={roles}
                error={errors.role}
                onChange={(role) => set({ role })}
            />
            <PasswordField
                hint={t('platform.staff.passwordHint')}
                value={form.password}
                error={errors.password}
                onChange={(password) => set({ password })}
            />
            <FormButtons
                label={t('platform.staff.add')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function ChangeRole({
    person,
    roles,
    onClose,
}: {
    person: Person;
    roles: Role[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [role, setRole] = useState<Role>(
        person.role === 'owner' ? roles[0] : person.role,
    );
    const [password, setPassword] = useState('');

    return (
        <FormDialog
            title={`${t('platform.staff.changeRole')}: ${isolate(person.name)}`}
            onClose={onClose}
            onSubmit={() =>
                router.patch(
                    update.url(person.id),
                    { role, password },
                    options(onClose),
                )
            }
        >
            <RoleChoice
                value={role}
                roles={roles}
                error={errors.role ?? errors.person}
                onChange={setRole}
            />
            <PasswordField
                hint={t('platform.staff.passwordHint')}
                value={password}
                error={errors.password}
                onChange={setPassword}
            />
            <FormButtons
                label={t('common.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

const STEPS = {
    link: {
        title: 'platform.admin.newLink',
        text: 'platform.staff.linkText',
        destructive: false,
    },
    twoFactor: {
        title: 'platform.staff.resetTwoFactor',
        text: 'platform.staff.resetTwoFactorText',
        destructive: true,
    },
    remove: {
        title: 'platform.staff.remove',
        text: 'platform.staff.removeText',
        destructive: true,
    },
} as const;

/** The steps that need no more than a yes and the password. */
function ConfirmStep({
    what,
    person,
    onClose,
}: {
    what: keyof typeof STEPS;
    person: Person;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [password, setPassword] = useState('');
    const step = STEPS[what];

    function submit() {
        if (what === 'link') {
            router.post(link.url(person.id), { password }, options(onClose));

            return;
        }
        router.delete(
            (what === 'remove' ? destroy : switchOff).url(person.id),
            {
                ...options(onClose),
                data: { password },
            },
        );
    }

    return (
        <FormDialog
            title={`${t(step.title)}: ${isolate(person.name)}`}
            text={t(step.text)}
            onClose={onClose}
            onSubmit={submit}
        >
            <PasswordField
                hint={t('platform.staff.passwordHint')}
                value={password}
                error={errors.password ?? errors.person}
                onChange={setPassword}
            />
            <FormButtons
                label={t(step.title)}
                processing={processing}
                destructive={step.destructive}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
