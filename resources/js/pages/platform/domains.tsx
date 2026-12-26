import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Plus } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { isolate } from '@/components/admissions/isolate';
import {
    ConfirmDialog,
    Field,
    FormButtons,
    formatDateTime,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Table, useMoneySave } from '@/components/finance/shared';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import {
    check,
    destroy,
    index,
    store,
    update,
} from '@/routes/platform/domains';
import { show } from '@/routes/platform/madrasas';

type OwnDomain = {
    id: number;
    host: string;
    url: string;
    madrasa: { id: number; name: string } | null;
    verified: boolean;
    /** The madrasa itself is open. A deleted one keeps its domain, but nothing opens there. */
    open: boolean;
    main: boolean;
    checkedAt: string | null;
    record: { name: string; value: string };
};

type Place = {
    id: number;
    name: string;
    city: string | null;
    address: string | null;
    website: boolean;
    main: boolean;
};

type Doing = { what: 'steps' | 'main' | 'remove'; id: number };

export default function PlatformDomains({
    domain,
    domains,
    madrasas,
    choices,
    filters,
}: {
    /** The platform's own domain, or null while the server has none. */
    domain: string | null;
    domains: OwnDomain[];
    madrasas: Paginated<Place>;
    choices: { id: number; name: string; city: string | null }[];
    filters: { search: string };
}) {
    const { t } = useI18n();
    const [adding, setAdding] = useState(false);
    const [doing, setDoing] = useState<Doing | null>(null);
    const [search, setSearch] = useState(filters.search);
    const chosen = domains.find((row) => row.id === doing?.id);

    // After a domain is written down, the next thing needed is its DNS record.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const id = (event as CustomEvent).detail?.flash?.domainAdded;
                if (id) setDoing({ what: 'steps', id });
            }),
        [],
    );

    return (
        <>
            <Head title={t('platform.domains.title')} />
            <PlatformPage
                title={t('platform.domains.title')}
                description={t('platform.domains.description')}
                action={
                    domain && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus aria-hidden="true" />
                            {t('platform.domains.add')}
                        </Button>
                    )
                }
            >
                {!domain && (
                    <section className={cardClass} role="note">
                        <h2 className="font-semibold">
                            {t('platform.domains.off')}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('platform.domains.offText')}{' '}
                            <code dir="ltr">PLATFORM_DOMAIN</code>
                        </p>
                    </section>
                )}

                {(domain || domains.length > 0) && (
                    <Panel
                        title={t('platform.domains.own')}
                        hint={t('platform.domains.ownHint')}
                    >
                        {domains.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.domains.none')}
                            </p>
                        ) : (
                            <Table
                                label={t('platform.domains.own')}
                                rows={domains}
                                wide
                                columns={[
                                    {
                                        label: t('platform.domains.domain'),
                                        main: true,
                                        cell: (row) => (
                                            <Address
                                                url={
                                                    domain &&
                                                    row.verified &&
                                                    row.open
                                                        ? row.url
                                                        : null
                                                }
                                            >
                                                {row.host}
                                            </Address>
                                        ),
                                    },
                                    {
                                        label: t('platform.domains.madrasa'),
                                        cell: (row) =>
                                            row.madrasa && (
                                                <MadrasaLink {...row.madrasa} />
                                            ),
                                    },
                                    {
                                        label: t('platform.field.status'),
                                        cell: (row) => (
                                            <DomainState row={row} />
                                        ),
                                    },
                                ]}
                                actions={(row) => (
                                    <DomainActions
                                        row={row}
                                        on={domain !== null}
                                        onDo={(what) =>
                                            setDoing({ what, id: row.id })
                                        }
                                    />
                                )}
                            />
                        )}
                    </Panel>
                )}

                <Panel
                    title={t('platform.domains.places')}
                    hint={t(
                        domain
                            ? 'platform.domains.placesHint'
                            : 'platform.domains.placesOffHint',
                    )}
                >
                    <form
                        onSubmit={(event: FormEvent) => {
                            event.preventDefault();
                            router.get(
                                index.url(),
                                search.trim() ? { search } : {},
                                { preserveState: true, preserveScroll: true },
                            );
                        }}
                        className="flex flex-wrap items-end gap-2"
                    >
                        <div className="min-w-0 flex-1 basis-64">
                            <Field label={t('platform.domains.search')}>
                                <input
                                    type="search"
                                    maxLength={100}
                                    className={inputClass}
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </Field>
                        </div>
                        <Button type="submit" className="h-10">
                            {t('platform.searchButton')}
                        </Button>
                    </form>
                    {madrasas.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('finance.noMatches')}
                        </p>
                    ) : (
                        <Table
                            label={t('platform.domains.places')}
                            rows={madrasas.data}
                            columns={[
                                {
                                    label: t('platform.domains.madrasa'),
                                    main: true,
                                    cell: (row) => (
                                        <MadrasaLink
                                            id={row.id}
                                            name={row.name}
                                        />
                                    ),
                                },
                                {
                                    label: t('platform.field.slug'),
                                    cell: (row) =>
                                        row.address && (
                                            <Address
                                                url={
                                                    domain || row.website
                                                        ? row.address
                                                        : null
                                                }
                                            >
                                                {row.address.replace(
                                                    /^https?:\/\/|\/$/g,
                                                    '',
                                                )}
                                            </Address>
                                        ),
                                },
                                {
                                    label: t('platform.domains.website'),
                                    cell: (row) => (
                                        <>
                                            <Pill
                                                tone={
                                                    row.website
                                                        ? 'good'
                                                        : 'quiet'
                                                }
                                            >
                                                {t(
                                                    row.website
                                                        ? 'website.on'
                                                        : 'website.off',
                                                )}
                                            </Pill>
                                            {row.main && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {t(
                                                        'platform.domains.alsoMain',
                                                    )}
                                                </span>
                                            )}
                                        </>
                                    ),
                                },
                            ]}
                        />
                    )}
                    <Pager links={madrasas.links} />
                </Panel>
            </PlatformPage>

            {adding && (
                <AddDomain choices={choices} onClose={() => setAdding(false)} />
            )}
            {chosen && domain && doing?.what === 'steps' && (
                <Steps
                    row={chosen}
                    domain={domain}
                    onClose={() => setDoing(null)}
                />
            )}
            {chosen && doing?.what === 'main' && (
                <MainStep row={chosen} onClose={() => setDoing(null)} />
            )}
            {chosen && doing?.what === 'remove' && (
                <RemoveStep row={chosen} onClose={() => setDoing(null)} />
            )}
        </>
    );
}

function Address({
    url,
    children,
}: {
    /** Null while nothing opens there. */
    url: string | null;
    children: string;
}) {
    return url ? (
        <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-1.5 break-all text-brand-ink underline-offset-2 hover:underline focus-visible:underline"
        >
            <bdi dir="ltr">{children}</bdi>
            <ExternalLink className="size-3.5 shrink-0" aria-hidden="true" />
        </a>
    ) : (
        <bdi dir="ltr" className="break-all">
            {children}
        </bdi>
    );
}

function MadrasaLink({ id, name }: { id: number; name: string }) {
    return (
        <Link
            href={show(id)}
            className="text-brand-ink underline-offset-2 hover:underline focus-visible:underline"
        >
            <bdi>{name}</bdi>
        </Link>
    );
}

function DomainState({ row }: { row: OwnDomain }) {
    const { t, locale } = useI18n();

    return (
        <>
            <span className="inline-flex flex-wrap gap-1">
                <Pill tone={row.verified ? 'good' : 'wait'}>
                    {t(
                        row.verified
                            ? 'platform.domains.verified'
                            : 'platform.domains.waiting',
                    )}
                </Pill>
                {row.main && (
                    <Pill tone="info">{t('platform.domains.main')}</Pill>
                )}
                {!row.open && (
                    <Pill tone="bad">{t('platform.domains.closed')}</Pill>
                )}
            </span>
            {!row.verified && row.checkedAt && (
                <span className="block text-xs text-muted-foreground">
                    {t('platform.domains.lastCheck', {
                        when: formatDateTime(row.checkedAt, locale),
                    })}
                </span>
            )}
        </>
    );
}

function DomainActions({
    row,
    on,
    onDo,
}: {
    row: OwnDomain;
    /** The server has a platform domain. Without one a domain can only be removed. */
    on: boolean;
    onDo: (what: Doing['what']) => void;
}) {
    const { t } = useI18n();

    return (
        <>
            {on && !row.verified && (
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => onDo('steps')}
                >
                    {t('platform.domains.steps')}
                </Button>
            )}
            {on && row.verified && (
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => onDo('main')}
                >
                    {t(
                        row.main
                            ? 'platform.domains.notMain'
                            : 'platform.domains.makeMain',
                    )}
                </Button>
            )}
            <Button
                size="sm"
                variant="outline"
                className="text-danger-ink hover:text-danger-ink"
                onClick={() => onDo('remove')}
            >
                {t('platform.domains.remove')}
            </Button>
        </>
    );
}

function AddDomain({
    choices,
    onClose,
}: {
    choices: { id: number; name: string; city: string | null }[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({ tenant_id: '', host: '' });

    return (
        <FormDialog
            title={t('platform.domains.add')}
            text={t('platform.domains.addText')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <Field
                label={t('platform.domains.madrasa')}
                needed
                error={errors.tenant_id}
            >
                <select
                    required
                    className={inputClass}
                    value={form.tenant_id}
                    onChange={(event) =>
                        setForm({ ...form, tenant_id: event.target.value })
                    }
                >
                    <option value="">{t('platform.domains.choose')}</option>
                    {choices.map((choice) => (
                        <option key={choice.id} value={choice.id}>
                            {[choice.name, choice.city]
                                .filter(Boolean)
                                .join(' · ')}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label={t('platform.domains.domain')}
                hint={t('platform.domains.domainHint')}
                needed
                error={errors.host}
            >
                <input
                    required
                    dir="ltr"
                    maxLength={255}
                    autoCapitalize="none"
                    autoComplete="off"
                    spellCheck={false}
                    placeholder="jamia-example.com"
                    className={`${inputClass} text-start`}
                    value={form.host}
                    onChange={(event) =>
                        setForm({ ...form, host: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={t('platform.domains.add')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function CopyLine({ label, value }: { label: string; value: string }) {
    const { t } = useI18n();
    const [copied, setCopied] = useState(false);

    return (
        <div className="grid gap-1">
            <span className="text-xs text-muted-foreground">{label}</span>
            <span className="flex gap-2">
                <input
                    readOnly
                    dir="ltr"
                    value={value}
                    aria-label={label}
                    onFocus={(event) => event.target.select()}
                    className={`${inputClass} font-mono text-xs`}
                />
                <Button
                    type="button"
                    variant="outline"
                    className="h-10"
                    onClick={() => {
                        // Where the clipboard is blocked, the field can still be selected.
                        navigator.clipboard
                            ?.writeText(value)
                            .then(() => setCopied(true))
                            .catch(() => undefined);
                    }}
                >
                    {t(copied ? 'logins.copied' : 'platform.domains.copy')}
                </Button>
            </span>
        </div>
    );
}

function Step({
    number,
    title,
    children,
}: {
    number: number;
    title: string;
    children: ReactNode;
}) {
    const { n } = useI18n();

    return (
        <li className="flex gap-3">
            <span
                aria-hidden="true"
                className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground"
            >
                {n(number)}
            </span>
            <div className="grid min-w-0 flex-1 gap-2">
                <p className="font-medium">{title}</p>
                {children}
            </div>
        </li>
    );
}

/** What the owner of the domain has to set up, and the check of it. */
function Steps({
    row,
    domain,
    onClose,
}: {
    row: OwnDomain;
    domain: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {t('platform.domains.stepsTitle', {
                            domain: isolate(row.host),
                        })}
                    </DialogTitle>
                    <DialogDescription>
                        {t('platform.domains.stepsText')}
                    </DialogDescription>
                </DialogHeader>
                <ol className="grid gap-5 text-sm">
                    <Step number={1} title={t('platform.domains.proof')}>
                        <p className="text-muted-foreground">
                            {t('platform.domains.proofText')}
                        </p>
                        <CopyLine
                            label={t('platform.domains.recordName')}
                            value={row.record.name}
                        />
                        <CopyLine
                            label={t('platform.domains.recordValue')}
                            value={row.record.value}
                        />
                    </Step>
                    <Step number={2} title={t('platform.domains.point')}>
                        <p className="text-muted-foreground">
                            {t('platform.domains.pointText', {
                                domain: isolate(domain),
                            })}
                        </p>
                    </Step>
                    <Step number={3} title={t('platform.domains.certificate')}>
                        <p className="text-muted-foreground">
                            {t('platform.domains.certificateText')}
                        </p>
                    </Step>
                </ol>
                {errors.host && (
                    <p role="alert" className="text-sm text-danger-ink">
                        {errors.host}
                    </p>
                )}
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('platform.domains.later')}
                    </Button>
                    <Button
                        type="button"
                        disabled={processing}
                        onClick={() =>
                            router.post(check.url(row.id), {}, options(onClose))
                        }
                    >
                        {t(
                            processing
                                ? 'platform.domains.checking'
                                : 'platform.domains.check',
                        )}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function MainStep({ row, onClose }: { row: OwnDomain; onClose: () => void }) {
    const { t } = useI18n();
    const { processing, options } = useMoneySave();
    const title = t(
        row.main ? 'platform.domains.notMain' : 'platform.domains.makeMain',
    );

    return (
        <ConfirmDialog
            title={`${title}: ${isolate(row.host)}`}
            text={t(
                row.main
                    ? 'platform.domains.notMainText'
                    : 'platform.domains.makeMainText',
            )}
            action={title}
            destructive={false}
            processing={processing}
            onClose={onClose}
            onConfirm={() =>
                router.patch(
                    update.url(row.id),
                    { main: !row.main },
                    options(onClose),
                )
            }
        />
    );
}

function RemoveStep({ row, onClose }: { row: OwnDomain; onClose: () => void }) {
    const { t } = useI18n();
    const { processing, options } = useMoneySave();

    return (
        <ConfirmDialog
            title={`${t('platform.domains.remove')}: ${isolate(row.host)}`}
            text={t('platform.domains.removeText')}
            action={t('platform.domains.remove')}
            processing={processing}
            onClose={onClose}
            onConfirm={() =>
                router.delete(destroy.url(row.id), options(onClose))
            }
        />
    );
}
