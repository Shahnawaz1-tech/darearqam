import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleAlert,
    CircleCheck,
    CircleX,
    Info,
    Search,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { QrScanner } from '@/components/attendance/qr-scanner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { Auth } from '@/types';

type Scan = {
    outcome: 'recorded' | 'duplicate' | 'unchanged';
    kind: 'student' | 'staff';
    name: string;
    identifier: string | null;
    className: string | null;
    sectionName: string | null;
    photo: string | null;
    status: string;
    session: string;
    time: string | null;
    recordedBy: string | null;
    reference: string;
};

type Match = {
    type: 'student' | 'staff';
    id: number;
    name: string;
    identifier: string | null;
    detail: string;
};

type Props = {
    scanUrl: string;
    manualUrl: string;
    search: string;
    matches: Match[];
};

const OUTCOME = {
    recorded: {
        icon: CircleCheck,
        style: 'border-emerald-600 bg-emerald-50 text-emerald-900',
    },
    duplicate: {
        icon: Info,
        style: 'border-sky-600 bg-sky-50 text-sky-900',
    },
    unchanged: {
        icon: CircleAlert,
        style: 'border-amber-600 bg-amber-50 text-amber-900',
    },
};

export default function AttendanceScan({
    scanUrl,
    manualUrl,
    search,
    matches,
}: Props) {
    const { t } = useTranslation();
    const page = usePage<{ auth: Auth }>();
    const sending = useRef(false);
    const [busy, setBusy] = useState(false);
    const [scan, setScan] = useState<Scan | null>(null);
    const [error, setError] = useState('');
    const [code, setCode] = useState('');
    const [term, setTerm] = useState(search);

    function record(url: string, data: Record<string, string | number>) {
        if (sending.current) {
            return;
        }

        sending.current = true;
        setBusy(true);
        setScan(null);
        setError('');

        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (response) =>
                setScan((response.props.flash as { scan?: Scan }).scan ?? null),
            onError: (errors) =>
                setError(Object.values(errors)[0] ?? t('scanner.failed')),
            onHttpException: (response) => {
                setError(
                    t(
                        response.status === 429
                            ? 'scanner.tooMany'
                            : 'scanner.failed',
                    ),
                );

                return false;
            },
            onNetworkError: () => {
                setError(t('scanner.failed'));

                return false;
            },
            onFinish: () => {
                sending.current = false;
                setBusy(false);
            },
        });
    }

    function findPeople() {
        router.get(
            page.url.split('?')[0],
            { search: term.trim() },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('scanner.title')} />
            <main className="mx-auto grid w-full max-w-2xl gap-5 p-4 sm:p-8">
                <Link
                    href="/dashboard"
                    className="flex w-fit items-center gap-2 text-sm text-muted-foreground"
                >
                    <ArrowLeft
                        className="size-4 rtl:rotate-180"
                        aria-hidden="true"
                    />
                    {t('scanner.back')}
                </Link>
                <header>
                    <h1 className="text-2xl font-bold">{t('scanner.title')}</h1>
                    <p className="mt-1 text-sm text-muted-foreground rtl:mt-3">
                        {t('scanner.intro')}
                    </p>
                    <p className="mt-1 text-sm font-medium">
                        {t('scanner.operator', {
                            name: page.props.auth.user.name,
                        })}
                    </p>
                </header>

                <div aria-live="assertive" className="empty:hidden">
                    {busy && (
                        <p className="rounded-xl border bg-card p-4 text-sm">
                            {t('scanner.searching')}
                        </p>
                    )}
                    {error && <Refusal message={error} />}
                    {scan && <Result key={scan.reference} scan={scan} />}
                </div>

                <section className="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                    <QrScanner
                        onCode={(value) => record(scanUrl, { token: value })}
                    />
                    <form
                        className="flex flex-col gap-2 sm:flex-row"
                        onSubmit={(event) => {
                            event.preventDefault();

                            if (code.trim()) {
                                record(scanUrl, { token: code.trim() });
                                setCode('');
                            }
                        }}
                    >
                        <Input
                            value={code}
                            onChange={(event) => setCode(event.target.value)}
                            autoComplete="off"
                            dir="ltr"
                            aria-label={t('scanner.codeLabel')}
                            placeholder={t('scanner.codeLabel')}
                            className="h-12 min-w-0 flex-1"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            className="h-12"
                            disabled={!code.trim() || busy}
                        >
                            {t('scanner.submit')}
                        </Button>
                    </form>
                </section>

                <section className="grid gap-3 rounded-xl border bg-card p-4 sm:p-5">
                    <h2 className="font-semibold">
                        {t('scanner.searchTitle')}
                    </h2>
                    <form
                        role="search"
                        className="flex gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            findPeople();
                        }}
                    >
                        <Input
                            value={term}
                            onChange={(event) => setTerm(event.target.value)}
                            maxLength={60}
                            aria-label={t('scanner.searchTitle')}
                            placeholder={t('scanner.searchHint')}
                            className="h-12 min-w-0 flex-1"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            className="h-12"
                            disabled={term.trim().length < 2}
                        >
                            <Search className="size-4" aria-hidden="true" />
                            {t('scanner.search')}
                        </Button>
                    </form>
                    {search.length >= 2 && matches.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t('scanner.noMatches')}
                        </p>
                    )}
                    <ul className="grid gap-2 empty:hidden">
                        {matches.map((match) => (
                            <li
                                key={`${match.type}-${match.id}`}
                                className="flex items-center justify-between gap-3 rounded-lg border p-3"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium break-words">
                                        {match.name}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {match.type === 'staff'
                                            ? t('scanner.staff')
                                            : [match.identifier, match.detail]
                                                  .filter(Boolean)
                                                  .join(' · ')}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    className="h-11 shrink-0"
                                    disabled={busy}
                                    onClick={() => {
                                        record(manualUrl, {
                                            type: match.type,
                                            id: match.id,
                                        });
                                        window.scrollTo({ top: 0 });
                                    }}
                                >
                                    {t('scanner.submit')}
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            </main>
        </>
    );
}

function Refusal({ message }: { message: string }) {
    const { t } = useTranslation();

    return (
        <div className="flex gap-3 rounded-xl border-2 border-red-600 bg-red-50 p-4 text-red-900">
            <CircleX className="size-6 shrink-0" aria-hidden="true" />
            <div>
                <p className="font-bold">{t('scanner.refused')}</p>
                <p className="text-sm">{message}</p>
            </div>
        </div>
    );
}

function Result({ scan }: { scan: Scan }) {
    const { t } = useTranslation();
    const [photoFailed, setPhotoFailed] = useState(false);
    const { icon: Icon, style } = OUTCOME[scan.outcome];
    const status = t(`scanner.status.${scan.status}`);

    return (
        <div className={`grid gap-3 rounded-xl border-2 p-4 ${style}`}>
            <p className="flex items-center gap-2 text-lg font-bold">
                <Icon className="size-6 shrink-0" aria-hidden="true" />
                {t(`scanner.${scan.outcome}`, { status })}
            </p>
            <div className="flex items-center gap-4">
                {scan.photo && !photoFailed ? (
                    <img
                        src={scan.photo}
                        alt=""
                        onError={() => setPhotoFailed(true)}
                        className="size-20 shrink-0 rounded-lg object-cover"
                    />
                ) : (
                    <div className="flex size-20 shrink-0 items-center justify-center rounded-lg bg-white text-2xl font-bold">
                        {scan.name.slice(0, 1)}
                    </div>
                )}
                <div className="min-w-0">
                    <p className="text-xl font-bold break-words">{scan.name}</p>
                    <p className="text-sm">
                        {scan.kind === 'staff'
                            ? t('scanner.staff')
                            : [
                                  scan.identifier,
                                  scan.className,
                                  scan.sectionName,
                              ]
                                  .filter(Boolean)
                                  .join(' · ')}
                    </p>
                    <p className="mt-1 text-xs">
                        {t('scanner.recordedAt', {
                            time: scan.time ?? '—',
                            session: t(`scanner.${scan.session}`),
                            name: scan.recordedBy ?? '—',
                        })}
                    </p>
                </div>
            </div>
        </div>
    );
}
