import { Fact, Outlook, Small } from '@/components/academics/outlook';
import {
    admissionState,
    dateProblems,
    daysIn,
    isDate,
    sessionStatus,
    type SessionDates,
    type SessionUse,
} from '@/components/academics/session-dates';
import {
    SessionPill,
    useHijriPeriod,
    usePeriod,
} from '@/components/academics/shared';
import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

const tag = (locale: string) => `${locale}-PK`;

/** A number of days or months, in the grammar of the language. */
export function useCount() {
    const { locale } = useI18n();

    return (value: number, unit: 'day' | 'month') =>
        new Intl.NumberFormat(`${tag(locale)}-u-nu-latn`, {
            style: 'unit',
            unit,
            unitDisplay: 'long',
        }).format(value);
}

/** How long a period is. */
function useLength() {
    const count = useCount();

    return (from: string, until: string) => {
        const days = daysIn(from, until);
        const months = Math.round(days / 30.44);

        return months < 2
            ? count(days, 'day')
            : `${count(months, 'month')} (${count(days, 'day')})`;
    };
}

/** What the form says so far: the state, the timeline and the length. */
export function SessionOutlook({
    name,
    use,
    dates,
    today,
    offset,
    counts,
}: {
    name: string;
    use: SessionUse;
    dates: SessionDates;
    today: string;
    /** How many days the moon of the madrasa is away from the calculated one. */
    offset: number;
    /** What already hangs on a session that exists. */
    counts?: { classes: number; enrollments: number };
}) {
    const { t, n, locale } = useI18n();
    const period = usePeriod();
    const hijri = useHijriPeriod(offset);
    const length = useLength();
    const status = sessionStatus(use, dates, today);
    const admissions = admissionState(use, dates, today);
    const wrong = Object.keys(dateProblems(dates)).length > 0;
    // Dates in the wrong order say nothing about the state.
    const settled = !wrong || use === 'off';
    const { starts_at, ends_at, admissions_open_at, admissions_close_at } =
        dates;
    const known = (date: string) => (isDate(date) ? date : null);
    const whole = (from: string, until: string) =>
        !wrong &&
        isDate(from) &&
        isDate(until) && <Small>{length(from, until)}</Small>;
    const admissionText = {
        off: t('academics.sessionForm.admission.off'),
        always: t('academics.sessionForm.admission.always'),
        later: t('academics.sessionForm.admission.later', {
            date: formatDate(known(admissions_open_at), locale),
        }),
        over: t('academics.sessionForm.admission.over', {
            date: formatDate(known(admissions_close_at), locale),
        }),
        today: t('academics.sessionForm.admission.today'),
    }[admissions];

    return (
        <Outlook
            label={t('academics.sessionForm.outlook')}
            name={name}
            pills={
                <>
                    {settled && <SessionPill status={status} />}
                    {use === 'current' && (
                        <Pill tone="info">{t('academics.current')}</Pill>
                    )}
                    {settled && status === 'upcoming' && (
                        <span>
                            {new Intl.RelativeTimeFormat(
                                `${tag(locale)}-u-nu-latn`,
                                { numeric: 'auto' },
                            ).format(daysIn(today, starts_at) - 1, 'day')}
                        </span>
                    )}
                </>
            }
            figure={
                !wrong && isDate(starts_at) && isDate(ends_at) ? (
                    <Timeline
                        dates={dates}
                        today={today}
                        faded={use === 'off'}
                    />
                ) : (
                    <p className="rounded-lg border border-dashed border-border p-3 text-sm text-muted-foreground">
                        {t(
                            wrong
                                ? 'academics.sessionForm.fixDates'
                                : 'academics.sessionForm.noPeriod',
                        )}
                    </p>
                )
            }
        >
            <Fact label={t('academics.sessionForm.study')} mark="bg-chart-1">
                {!wrong && hijri(known(starts_at), known(ends_at))}
                <Small>{period(known(starts_at), known(ends_at))}</Small>
                {whole(starts_at, ends_at)}
            </Fact>
            <Fact
                label={t('academics.sessionForm.admissions')}
                mark="bg-chart-2"
            >
                {settled && admissionText}
                {(known(admissions_open_at) ?? known(admissions_close_at)) && (
                    <Small>
                        {period(
                            known(admissions_open_at),
                            known(admissions_close_at),
                        )}
                    </Small>
                )}
                {whole(admissions_open_at, admissions_close_at)}
            </Fact>
            {counts && (
                <>
                    <Fact label={t('nav.classes')}>{n(counts.classes)}</Fact>
                    <Fact label={t('academics.sessionForm.enrollments')}>
                        {n(counts.enrollments)}
                    </Fact>
                </>
            )}
        </Outlook>
    );
}

/** Study above, admissions below, on one line of time. The dates stand beside it in words. */
function Timeline({
    dates,
    today,
    faded,
}: {
    dates: SessionDates;
    today: string;
    faded: boolean;
}) {
    const { t, locale } = useI18n();
    const { starts_at, ends_at } = dates;
    const open = isDate(dates.admissions_open_at)
        ? dates.admissions_open_at
        : starts_at;
    const close = isDate(dates.admissions_close_at)
        ? dates.admissions_close_at
        : ends_at;
    // Admissions may open, and even close, before the first day of study.
    const from = [starts_at, open, close].sort()[0];
    const span = daysIn(from, ends_at);
    const place = (first: string, last: string) => ({
        insetInlineStart: `${((daysIn(from, first) - 1) / span) * 100}%`,
        width: `${(daysIn(first, last) / span) * 100}%`,
    });

    return (
        <div aria-hidden="true" className={faded ? 'opacity-50' : ''}>
            <div className="relative grid gap-1.5 py-1">
                <Bar style={place(starts_at, ends_at)} color="bg-chart-1" />
                {open <= close && (
                    <Bar style={place(open, close)} color="bg-chart-2" />
                )}
                {today >= from && today <= ends_at && (
                    <span
                        className="absolute inset-y-0 w-0.5 bg-foreground"
                        style={{
                            insetInlineStart: place(today, today)
                                .insetInlineStart,
                        }}
                        title={t('academics.sessionForm.today')}
                    />
                )}
            </div>
            <div className="mt-1 flex justify-between gap-2 text-xs text-muted-foreground">
                <span>{formatDate(from, locale)}</span>
                <span>{formatDate(ends_at, locale)}</span>
            </div>
        </div>
    );
}

function Bar({
    style,
    color,
}: {
    style: { insetInlineStart: string; width: string };
    color: string;
}) {
    return (
        <span className="relative block h-2.5 rounded-full bg-subtle">
            <span
                className={`absolute inset-y-0 min-w-1.5 rounded-full ${color}`}
                style={style}
            />
        </span>
    );
}
