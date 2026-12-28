import { Head, router, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, CircleX, Info, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { QrScanner } from '@/components/attendance/qr-scanner';
import {
    AttendancePage,
    useAttendanceWords,
} from '@/components/attendance/shared';
import type { Session } from '@/components/attendance/types';
import {
    Field,
    formatClock,
    formatDateTime,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Panel, Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { Auth } from '@/types';
import { isolate } from '@/lib/utils';

type Scan = {
    outcome: 'recorded' | 'left' | 'duplicate' | 'unchanged';
    kind: 'student' | 'staff';
    name: string;
    identifier: string | null;
    className: string | null;
    sectionName: string | null;
    photo: string | null;
    status: string;
    direction: 'in' | 'out';
    sessionName: string;
    date: string;
    time: string | null;
    checkIn: string | null;
    checkOut: string | null;
    leftEarly: boolean;
    onLeave: boolean;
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

type Desk = {
    date: string;
    session: string;
    direction: 'in' | 'out';
    mode: '' | 'student' | 'staff';
};

type Props = {
    scanUrl: string;
    manualUrl: string;
    search: string;
    matches: Match[];
    desk: Desk;
    today: string;
    sessions: (Session & { state: 'open' | 'early' | 'closed' })[];
    may: {
        date: boolean;
        staff: boolean;
        students: boolean;
        after_close: boolean;
    };
    recent: {
        id: number;
        name: string | null;
        kind: 'student' | 'staff' | null;
        outcome: string;
        reason: string | null;
        direction: 'in' | 'out';
        method: 'card' | 'manual';
        session: string;
        at: string | null;
    }[];
};

const OUTCOME = {
    recorded: {
        icon: CircleCheck,
        style: 'border-emerald-600 bg-emerald-50 text-emerald-900',
    },
    left: {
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

/** Between two signs of a USB scanner; nobody types this fast. */
const SCANNER_PAUSE_MS = 120;
/** The shortest code on a card. */
const CODE_LENGTH = 20;

/**
 * A USB or Bluetooth scanner types the code and presses Enter. It works
 * without clicking into a field first; typing in a field is left alone.
 */
function useHandScanner(onCode: (code: string) => void) {
    const handler = useRef(onCode);

    useEffect(() => {
        handler.current = onCode;
    }, [onCode]);

    useEffect(() => {
        let typed = '';
        let last = 0;
        const listen = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            if (target?.closest('input, textarea, select, [role=dialog]'))
                return;
            if (event.timeStamp - last > SCANNER_PAUSE_MS) typed = '';
            last = event.timeStamp;
            if (event.key === 'Enter') {
                if (typed.length >= CODE_LENGTH) {
                    // Enter would also press the button that has the focus.
                    event.preventDefault();
                    handler.current(typed);
                }
                typed = '';
            } else if (event.key.length === 1) typed += event.key;
        };
        window.addEventListener('keydown', listen);

        return () => window.removeEventListener('keydown', listen);
    }, []);
}

export default function AttendanceScan({
    scanUrl,
    manualUrl,
    search,
    matches,
    desk,
    today,
    sessions,
    may,
    recent,
}: Props) {
    const { t, locale } = useI18n();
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

        // The server checks all of this again; it only says what the desk is set to.
        const { mode, ...set } = desk;

        router.post(
            url,
            { ...data, ...set, ...(mode && { mode }) },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (response) => {
                    const result = (response.props.flash as { scan?: Scan })
                        .scan;

                    // Without an answer nobody may believe that the card was taken.
                    if (result) {
                        setScan(result);
                    } else {
                        setError(t('scanner.failed'));
                    }
                },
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
            },
        );
    }

    useHandScanner((value) => {
        if (may.students || may.staff) record(scanUrl, { token: value });
    });

    function findPeople() {
        router.get(page.url.split('?')[0], query({ search: term.trim() }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    function query(change: Partial<Desk> & { search?: string }) {
        return Object.fromEntries(
            Object.entries({ ...desk, search, ...change }).filter(
                ([, value]) => value !== '',
            ),
        );
    }

    function setDesk(change: Partial<Desk>) {
        setScan(null);
        setError('');
        router.get(page.url.split('?')[0], query(change), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    // Another desk may be scanning at the same time.
    useRefresh(30000, ['recent', 'sessions']);
    const session = sessions.find((one) => one.key === desk.session);
    const blocked =
        session?.state === 'early' ||
        (session?.state === 'closed' &&
            desk.direction === 'in' &&
            !may.after_close);

    return (
        <AttendancePage
            title={t('scanner.title')}
            hint={`${t('scanner.intro')} ${t('scanner.operator', { name: page.props.auth.user.name })}`}
        >
            <Head title={t('scanner.title')} />
            {!may.students && !may.staff ? (
                <p
                    role="status"
                    className={`${cardClass} border-warning-border bg-warning-soft text-sm text-warning-ink`}
                >
                    {t('scanner.off')}
                </p>
            ) : (
                <>
                    <DeskSettings
                        desk={desk}
                        today={today}
                        sessions={sessions}
                        may={may}
                        onChange={setDesk}
                    />
                    {blocked && session && (
                        <p
                            role="status"
                            className={`${cardClass} border-warning-border bg-warning-soft !p-3 text-sm text-warning-ink`}
                        >
                            {session.state === 'early'
                                ? t('scanner.early', {
                                      session: session.name,
                                      time: session.starts
                                          ? formatClock(session.starts, locale)
                                          : '',
                                  })
                                : t('scanner.closed', {
                                      session: session.name,
                                  })}
                        </p>
                    )}
                    <div className="grid items-start gap-4 lg:grid-cols-2">
                        <div className="grid gap-4">
                            <div aria-live="assertive" className="empty:hidden">
                                {busy && (
                                    <p className="rounded-xl border bg-card p-4 text-sm">
                                        {t('scanner.searching')}
                                    </p>
                                )}
                                {error && <Refusal message={error} />}
                                {scan && (
                                    <Result key={scan.reference} scan={scan} />
                                )}
                            </div>

                            <section className="grid gap-4 rounded-2xl border border-border bg-card p-4 sm:p-5">
                                <QrScanner
                                    onCode={(value) =>
                                        record(scanUrl, { token: value })
                                    }
                                />
                                <form
                                    className="flex flex-col gap-2 sm:flex-row"
                                    onSubmit={(event) => {
                                        event.preventDefault();

                                        if (code.trim()) {
                                            record(scanUrl, {
                                                token: code.trim(),
                                            });
                                            setCode('');
                                        }
                                    }}
                                >
                                    <Input
                                        value={code}
                                        onChange={(event) =>
                                            setCode(event.target.value)
                                        }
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
                                <p className="text-xs text-muted-foreground">
                                    {t('scanner.usbHint')}
                                </p>
                            </section>
                        </div>
                        <div className="grid gap-4">
                            <section className="grid gap-3 rounded-2xl border border-border bg-card p-4 sm:p-5">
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
                                        onChange={(event) =>
                                            setTerm(event.target.value)
                                        }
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
                                        <Search
                                            className="size-4"
                                            aria-hidden="true"
                                        />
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
                                                        : [
                                                              match.identifier,
                                                              match.detail,
                                                          ]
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
                            <Recent recent={recent} />
                        </div>
                    </div>
                </>
            )}
        </AttendancePage>
    );
}

function DeskSettings({
    desk,
    today,
    sessions,
    may,
    onChange,
}: Pick<Props, 'desk' | 'today' | 'sessions' | 'may'> & {
    onChange: (change: Partial<Desk>) => void;
}) {
    const { t, locale } = useI18n();
    const hours = (session: Session) =>
        session.starts && session.ends
            ? ` (${formatClock(session.starts, locale)} – ${formatClock(session.ends, locale)})`
            : '';

    return (
        <section
            aria-label={t('scanner.desk')}
            className={`${cardClass} grid grid-cols-2 gap-3 lg:grid-cols-4`}
        >
            <Field label={t('attendance.date')}>
                {may.date ? (
                    <input
                        type="date"
                        required
                        max={today}
                        className={inputClass}
                        value={desk.date}
                        onChange={(event) =>
                            event.target.value &&
                            onChange({ date: event.target.value })
                        }
                    />
                ) : (
                    <input
                        readOnly
                        className={inputClass}
                        value={formatDate(desk.date, locale)}
                    />
                )}
            </Field>
            <Field label={t('attendance.session')}>
                <select
                    className={inputClass}
                    value={desk.session}
                    onChange={(event) =>
                        onChange({ session: event.target.value })
                    }
                >
                    {sessions.map((session) => (
                        <option key={session.key} value={session.key}>
                            {session.name}
                            {hours(session)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label={t('scanner.direction')}>
                <select
                    className={inputClass}
                    value={desk.direction}
                    onChange={(event) =>
                        onChange({
                            direction: event.target.value as Desk['direction'],
                        })
                    }
                >
                    <option value="in">{t('scanner.coming')}</option>
                    <option value="out">{t('scanner.going')}</option>
                </select>
            </Field>
            <Field label={t('scanner.who')}>
                <select
                    className={inputClass}
                    value={desk.mode}
                    disabled={!may.staff || !may.students}
                    onChange={(event) =>
                        onChange({ mode: event.target.value as Desk['mode'] })
                    }
                >
                    {may.staff && may.students && (
                        <option value="">{t('scanner.everybody')}</option>
                    )}
                    {may.students && (
                        <option value="student">
                            {t('attendance.view.students')}
                        </option>
                    )}
                    {may.staff && (
                        <option value="staff">
                            {t('attendance.view.team')}
                        </option>
                    )}
                </select>
            </Field>
        </section>
    );
}

/** What was scanned today by the people this desk may see. */
function Recent({ recent }: Pick<Props, 'recent'>) {
    const { t, locale } = useI18n();
    const tones = {
        recorded: 'good',
        left: 'good',
        duplicate: 'info',
        unchanged: 'wait',
    } as const;

    return (
        <Panel title={t('scanner.recent')}>
            {recent.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('scanner.noScans')}
                </p>
            ) : (
                <ul className="max-h-96 divide-y divide-border overflow-y-auto text-sm">
                    {recent.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                        >
                            <div className="min-w-0">
                                <p className="font-medium break-words">
                                    <bdi>
                                        {item.name ?? t('scanner.unknown')}
                                    </bdi>
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    <bdi>{item.session}</bdi> ·{' '}
                                    {t(
                                        item.direction === 'out'
                                            ? 'scanner.going'
                                            : 'scanner.coming',
                                    )}
                                    {item.at &&
                                        ` · ${formatDateTime(item.at, locale)}`}
                                    {item.reason &&
                                        ` · ${t(`scanner.reason.${item.reason}` as TranslationKey)}`}
                                </p>
                            </div>
                            <Pill
                                tone={
                                    tones[item.outcome as keyof typeof tones] ??
                                    'bad'
                                }
                            >
                                {t(
                                    `scanner.outcome.${item.outcome}` as TranslationKey,
                                )}
                            </Pill>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

function Refusal({ message }: { message: string }) {
    const { t } = useI18n();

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
    const { t, locale } = useI18n();
    const words = useAttendanceWords();
    const [photoFailed, setPhotoFailed] = useState(false);
    const { icon: Icon, style } = OUTCOME[scan.outcome];
    const status = words.status(scan.status);
    const isStaff = scan.kind === 'staff';
    const facts: [TranslationKey, string | null][] = [
        [
            isStaff ? 'scanner.who' : 'scanner.studentId',
            isStaff ? t('scanner.staff') : scan.identifier,
        ],
        ['classwork.class', scan.className],
        ['classwork.section', scan.sectionName],
        [
            'attendance.status',
            [
                status,
                scan.leftEarly && t('scanner.leftEarly'),
                scan.onLeave && t('attendance.onLeave'),
            ]
                .filter(Boolean)
                .join(' · '),
        ],
        ['attendance.date', formatDate(scan.date, locale)],
        [
            'attendance.time',
            words.times(scan.checkIn, scan.checkOut) ||
                (scan.time ? formatClock(scan.time.slice(0, 5), locale) : null),
        ],
        ['attendance.session', scan.sessionName],
    ];

    return (
        <div className={`grid gap-3 rounded-xl border-2 p-4 ${style}`}>
            <p className="flex items-center gap-2 text-lg font-bold">
                <Icon className="size-6 shrink-0" aria-hidden="true" />
                {t(`scanner.${scan.outcome}`, { status })}
            </p>
            <div className="flex items-start gap-4">
                {scan.photo && !photoFailed ? (
                    <img
                        src={scan.photo}
                        alt=""
                        onError={() => setPhotoFailed(true)}
                        className="size-24 shrink-0 rounded-lg object-cover"
                    />
                ) : (
                    <div className="flex size-24 shrink-0 items-center justify-center rounded-lg bg-white text-2xl font-bold">
                        {Array.from(scan.name)[0]}
                    </div>
                )}
                <div className="min-w-0 flex-1">
                    <p className="text-xl font-bold break-words">
                        <bdi>{scan.name}</bdi>
                    </p>
                    <dl className="mt-1 grid grid-cols-[repeat(auto-fit,minmax(7rem,1fr))] gap-x-4 gap-y-1.5 text-sm">
                        {facts.map(
                            ([label, value]) =>
                                value && (
                                    <div key={label} className="min-w-0">
                                        <dt className="text-xs opacity-80">
                                            {t(label)}
                                        </dt>
                                        <dd className="font-semibold break-words">
                                            <bdi>{value}</bdi>
                                        </dd>
                                    </div>
                                ),
                        )}
                    </dl>
                    {scan.recordedBy && (
                        <p className="mt-2 text-xs">
                            {t('scanner.by', {
                                name: isolate(scan.recordedBy),
                            })}
                        </p>
                    )}
                </div>
            </div>
        </div>
    );
}
