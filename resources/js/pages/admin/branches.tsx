import { Head, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { cardClass, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Branch = {
    id: number;
    name: string;
    active: boolean;
    classes: number;
    students: number;
    staff: number;
    canDelete: boolean;
};
type SchoolClass = {
    id: number;
    name: string;
    session: string | null;
    branchId: number | null;
    students: number;
};
type Person = {
    id: number;
    name: string;
    email: string;
    role: 'branch_admin' | 'staff' | 'member' | 'accountant';
    branchId: number | null;
};
type Props = {
    branches: Branch[];
    classes: SchoolClass[];
    people: Person[];
    canAppoint: boolean;
};

type Confirm = {
    title: string;
    text: string;
    action: string;
    run: () => void;
};

const base = '/admin/branches';

export default function Branches({
    branches,
    classes,
    people,
    canAppoint,
}: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [form, setForm] = useState<{
        id: number | null;
        name: string;
        is_active: boolean;
    } | null>(null);
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const [classSearch, setClassSearch] = useState('');
    const [personSearch, setPersonSearch] = useState('');
    const [processing, setProcessing] = useState(false);

    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setProcessing(true),
        onSuccess: (page: { props: Record<string, unknown> }) => {
            const flash = page.props.flash as { success?: string };
            if (flash?.success) toast.success(flash.success);
            setForm(null);
        },
        onError: (failed: Record<string, string>) => {
            const message = failed.branch ?? failed.branch_id;
            if (message) toast.error(message);
        },
        onFinish: () => {
            setProcessing(false);
            setConfirm(null);
        },
    };

    const branchName = (id: number | null) =>
        branches.find((branch) => branch.id === id)?.name ?? t('branches.none');

    /** Active branches, and the current one even if it was made inactive. */
    const choices = (current: number | null) =>
        branches.filter((branch) => branch.active || branch.id === current);

    const matches = (search: string, text: string) =>
        text.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase());
    const shownClasses = classes.filter((item) =>
        matches(classSearch, item.name),
    );
    const shownPeople = people.filter((person) =>
        matches(personSearch, `${person.name} ${person.email}`),
    );

    function save(event: FormEvent) {
        event.preventDefault();
        if (!form) return;
        const data = { name: form.name, is_active: form.is_active };
        if (form.id === null) router.post(base, data, options);
        else router.patch(`${base}/${form.id}`, data, options);
    }

    function moveClass(item: SchoolClass, branchId: number | null) {
        setConfirm({
            title: t('branches.moveTitle'),
            text: t('branches.moveText', {
                name: item.name,
                students: item.students,
                branch: branchName(branchId),
            }),
            action: t('branches.move'),
            run: () =>
                router.patch(
                    `${base}/classes/${item.id}`,
                    { branch_id: branchId },
                    options,
                ),
        });
    }

    function assign(
        person: Person,
        data: { branch_id: number | null; branch_admin?: boolean },
    ) {
        router.patch(`${base}/people/${person.id}`, data, options);
    }

    return (
        <>
            <Head title={t('branches.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('branches.title')}
                    description={t('branches.description')}
                    actions={
                        <Button
                            onClick={() =>
                                setForm({
                                    id: null,
                                    name: '',
                                    is_active: true,
                                })
                            }
                        >
                            <Plus className="size-4" />
                            {t('branches.new')}
                        </Button>
                    }
                />

                {branches.length === 0 ? (
                    <p
                        className={`${cardClass} text-center text-sm text-muted-foreground`}
                    >
                        {t('branches.empty')}
                    </p>
                ) : (
                    <>
                        <section className="grid gap-3 sm:grid-cols-2">
                            {branches.map((branch) => (
                                <article
                                    key={branch.id}
                                    className={`${cardClass} flex flex-col gap-3`}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <h2 className="min-w-0 text-lg font-semibold break-words">
                                            <bdi>{branch.name}</bdi>
                                        </h2>
                                        {!branch.active && (
                                            <span className="rounded-md bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground">
                                                {t('branches.inactive')}
                                            </span>
                                        )}
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {t('branches.counts', {
                                            classes: branch.classes,
                                            students: branch.students,
                                            staff: branch.staff,
                                        })}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setForm({
                                                    id: branch.id,
                                                    name: branch.name,
                                                    is_active: branch.active,
                                                })
                                            }
                                        >
                                            <Pencil className="size-4" />
                                            {t('branches.edit')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={!branch.canDelete}
                                            onClick={() =>
                                                setConfirm({
                                                    title: t('branches.delete'),
                                                    text: t(
                                                        'branches.deleteConfirm',
                                                        {
                                                            name: branch.name,
                                                        },
                                                    ),
                                                    action: t(
                                                        'branches.delete',
                                                    ),
                                                    run: () =>
                                                        router.delete(
                                                            `${base}/${branch.id}`,
                                                            options,
                                                        ),
                                                })
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            {t('branches.delete')}
                                        </Button>
                                    </div>
                                    {!branch.canDelete && (
                                        <p className="text-xs text-muted-foreground">
                                            {t('branches.deleteBlocked')}
                                        </p>
                                    )}
                                </article>
                            ))}
                        </section>

                        <section className={`${cardClass} flex flex-col gap-3`}>
                            <div>
                                <h2 className="text-lg font-semibold">
                                    {t('branches.classes')}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t('branches.classesHint')}
                                </p>
                            </div>
                            <input
                                className={inputClass}
                                type="search"
                                aria-label={t('branches.searchClasses')}
                                placeholder={t('branches.searchClasses')}
                                value={classSearch}
                                onChange={(event) =>
                                    setClassSearch(event.target.value)
                                }
                            />
                            <ul className="divide-y divide-border">
                                {shownClasses.map((item) => (
                                    <li
                                        key={item.id}
                                        className="grid gap-2 py-3 sm:grid-cols-[1fr_16rem] sm:items-center"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-medium break-words">
                                                <bdi>{item.name}</bdi>
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {t('branches.students', {
                                                    students: item.students,
                                                })}
                                                {item.session
                                                    ? ` · ${item.session}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <select
                                            className={inputClass}
                                            aria-label={t(
                                                'branches.branchFor',
                                                { name: item.name },
                                            )}
                                            value={item.branchId ?? ''}
                                            disabled={processing}
                                            onChange={(event) =>
                                                moveClass(
                                                    item,
                                                    event.target.value
                                                        ? Number(
                                                              event.target
                                                                  .value,
                                                          )
                                                        : null,
                                                )
                                            }
                                        >
                                            <option value="">
                                                {t('branches.none')}
                                            </option>
                                            {choices(item.branchId).map(
                                                (branch) => (
                                                    <option
                                                        key={branch.id}
                                                        value={branch.id}
                                                    >
                                                        {branch.name}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </li>
                                ))}
                            </ul>
                            {shownClasses.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('branches.noMatches')}
                                </p>
                            )}
                        </section>

                        <section className={`${cardClass} flex flex-col gap-3`}>
                            <div>
                                <h2 className="text-lg font-semibold">
                                    {t('branches.people')}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {t('branches.peopleHint')}
                                </p>
                            </div>
                            <input
                                className={inputClass}
                                type="search"
                                aria-label={t('branches.searchPeople')}
                                placeholder={t('branches.searchPeople')}
                                value={personSearch}
                                onChange={(event) =>
                                    setPersonSearch(event.target.value)
                                }
                            />
                            <InputError message={errors.branch_id} />
                            <ul className="divide-y divide-border">
                                {shownPeople.map((person) => {
                                    const isAdmin =
                                        person.role === 'branch_admin';

                                    return (
                                        <li
                                            key={person.id}
                                            className="grid gap-2 py-3 md:grid-cols-[1fr_16rem_13rem] md:items-center"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium break-words">
                                                    <bdi>{person.name}</bdi>
                                                </p>
                                                <p className="text-xs break-all text-muted-foreground">
                                                    {t(
                                                        `branches.role.${person.role}` as TranslationKey,
                                                    )}{' '}
                                                    · <bdi>{person.email}</bdi>
                                                </p>
                                            </div>
                                            <select
                                                className={inputClass}
                                                aria-label={t(
                                                    'branches.branchFor',
                                                    { name: person.name },
                                                )}
                                                value={person.branchId ?? ''}
                                                disabled={
                                                    processing ||
                                                    (isAdmin && !canAppoint)
                                                }
                                                onChange={(event) =>
                                                    assign(person, {
                                                        branch_id: event.target
                                                            .value
                                                            ? Number(
                                                                  event.target
                                                                      .value,
                                                              )
                                                            : null,
                                                    })
                                                }
                                            >
                                                <option
                                                    value=""
                                                    disabled={isAdmin}
                                                >
                                                    {t('branches.noBranch')}
                                                </option>
                                                {choices(person.branchId).map(
                                                    (branch) => (
                                                        <option
                                                            key={branch.id}
                                                            value={branch.id}
                                                        >
                                                            {branch.name}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            {canAppoint &&
                                                person.role !==
                                                    'accountant' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={
                                                            processing ||
                                                            person.branchId ===
                                                                null
                                                        }
                                                        onClick={() =>
                                                            setConfirm({
                                                                title: t(
                                                                    isAdmin
                                                                        ? 'branches.removeAdmin'
                                                                        : 'branches.makeAdmin',
                                                                ),
                                                                text: t(
                                                                    isAdmin
                                                                        ? 'branches.removeAdminText'
                                                                        : 'branches.makeAdminText',
                                                                    {
                                                                        name: person.name,
                                                                        branch: branchName(
                                                                            person.branchId,
                                                                        ),
                                                                    },
                                                                ),
                                                                action: t(
                                                                    'branches.confirm',
                                                                ),
                                                                run: () =>
                                                                    assign(
                                                                        person,
                                                                        {
                                                                            branch_id:
                                                                                person.branchId,
                                                                            branch_admin:
                                                                                !isAdmin,
                                                                        },
                                                                    ),
                                                            })
                                                        }
                                                    >
                                                        {t(
                                                            isAdmin
                                                                ? 'branches.removeAdmin'
                                                                : 'branches.makeAdmin',
                                                        )}
                                                    </Button>
                                                )}
                                        </li>
                                    );
                                })}
                            </ul>
                            {shownPeople.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('branches.noMatches')}
                                </p>
                            )}
                        </section>
                    </>
                )}
            </AdminPageContent>

            <Dialog
                open={form !== null}
                onOpenChange={(open) => !open && setForm(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {t(
                                form?.id === null
                                    ? 'branches.new'
                                    : 'branches.edit',
                            )}
                        </DialogTitle>
                        <DialogDescription>
                            {t('branches.formHint')}
                        </DialogDescription>
                    </DialogHeader>
                    {form && (
                        <form onSubmit={save} className="grid gap-3">
                            <label className="grid gap-1 text-sm font-medium">
                                {t('branches.name')}
                                <input
                                    className={inputClass}
                                    dir="auto"
                                    value={form.name}
                                    maxLength={100}
                                    required
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            name: event.target.value,
                                        })
                                    }
                                />
                            </label>
                            <InputError message={errors.name} />
                            <label className="flex items-center gap-2 text-sm font-medium">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.is_active}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            is_active: event.target.checked,
                                        })
                                    }
                                />
                                {t('branches.active')}
                            </label>
                            <div className="flex flex-wrap justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setForm(null)}
                                >
                                    {t('branches.cancel')}
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {t('branches.save')}
                                </Button>
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{confirm?.title}</DialogTitle>
                        <DialogDescription>{confirm?.text}</DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setConfirm(null)}
                        >
                            {t('branches.cancel')}
                        </Button>
                        <Button
                            disabled={processing}
                            onClick={() => confirm?.run()}
                        >
                            {confirm?.action}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
