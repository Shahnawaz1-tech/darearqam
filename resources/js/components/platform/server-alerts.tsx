import { router } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { isolate } from '@/components/admissions/isolate';
import { formatDateTime, useSave } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { email as sendTest } from '@/routes/platform/server';

export type ServerFailures = {
    what: string;
    /** File and line of the program. */
    place: string;
    /** Pattern of the address, such as students/{student}. Null: work in the background. */
    page: string | null;
    count: number;
    first: string;
    last: string;
}[];

/** The emails about this server, and the errors that the software had lately. */
export function ServerAlerts({
    testEmail,
    failures,
}: {
    /** To whom a test would go. Null: no email leaves this server. */
    testEmail: string | null;
    failures: ServerFailures;
}) {
    const { t, n, locale } = useI18n();
    const { processing, options } = useSave();

    return (
        <section aria-labelledby="alerts" className={`${cardClass} min-w-0`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 basis-72">
                    <h2 id="alerts" className="font-semibold">
                        {t('platform.alerts.title')}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('platform.alerts.text')}
                    </p>
                </div>
                <Button
                    variant="outline"
                    disabled={processing || testEmail === null}
                    aria-describedby="alerts-test"
                    onClick={() => router.post(sendTest.url(), {}, options())}
                >
                    <Send aria-hidden="true" className="rtl:-scale-x-100" />
                    {t('platform.alerts.test')}
                </Button>
            </div>
            <p
                id="alerts-test"
                className={`mt-3 text-sm break-words ${testEmail === null ? 'rounded-xl bg-warning-soft p-3 text-warning-ink' : 'text-muted-foreground'}`}
            >
                {testEmail === null
                    ? t('platform.alerts.noEmail')
                    : t('platform.alerts.to', { email: isolate(testEmail) })}
            </p>

            <h3 className="mt-5 text-sm font-semibold">
                {t('platform.alerts.errors')}
            </h3>
            {failures.length === 0 ? (
                <p className="mt-2 rounded-xl bg-muted p-4 text-sm text-muted-foreground">
                    {t('platform.alerts.none')}
                </p>
            ) : (
                <>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('platform.alerts.show')}
                    </p>
                    <ul className="mt-2 divide-y divide-border">
                        {failures.map((failure) => (
                            <li
                                key={`${failure.what} ${failure.place}`}
                                className="flex flex-wrap items-start justify-between gap-x-6 gap-y-1 py-3 text-sm"
                            >
                                <div className="min-w-0 flex-1 basis-64">
                                    <p
                                        dir="ltr"
                                        className="font-medium break-all rtl:text-end"
                                    >
                                        {failure.what}
                                    </p>
                                    <p
                                        dir="ltr"
                                        className="mt-0.5 font-mono text-xs break-all text-muted-foreground rtl:text-end"
                                    >
                                        {failure.place}
                                    </p>
                                    <p className="mt-0.5 break-all text-muted-foreground">
                                        {failure.page === null
                                            ? t('platform.alerts.background')
                                            : t('platform.alerts.page', {
                                                  page: isolate(
                                                      `/${failure.page.replace(/^\//, '')}`,
                                                  ),
                                              })}
                                    </p>
                                </div>
                                <p className="text-muted-foreground">
                                    {t('platform.alerts.times', {
                                        count: n(failure.count),
                                        when: formatDateTime(
                                            failure.last,
                                            locale,
                                        ),
                                    })}
                                </p>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </section>
    );
}
