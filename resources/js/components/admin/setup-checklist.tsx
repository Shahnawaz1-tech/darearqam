import { Link, router } from '@inertiajs/react';
import { Circle, CircleCheck } from 'lucide-react';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index as sessions } from '@/routes/admin/academic-sessions';
import { create as admission } from '@/routes/admin/admission';
import { edit as settings } from '@/routes/admin/settings';
import { dismiss } from '@/routes/admin/setup';
import { index as staff } from '@/routes/admin/staff';

const HREF = {
    details: settings.url(),
    session: sessions.url(),
    classes: '/admin/classes',
    teachers: staff.url(),
    students: admission.url(),
};

export type SetupStep = { key: keyof typeof HREF; done: boolean };

/** First steps of a new madrasa, ticked from its real records. */
export function SetupChecklist({ steps }: { steps: SetupStep[] }) {
    const { t } = useI18n();

    return (
        <div className="bg-page p-3 pb-0 sm:p-5 sm:pb-0 lg:p-7 lg:pb-0">
            <section className={cardClass} aria-labelledby="setup-title">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 id="setup-title" className="font-semibold">
                            {t('setup.title')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('setup.progress', {
                                done: steps.filter((step) => step.done).length,
                                total: steps.length,
                            })}
                        </p>
                    </div>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                            router.post(
                                dismiss.url(),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        {t('setup.hide')}
                    </Button>
                </div>
                <ol className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                    {steps.map(({ key, done }) => {
                        const Icon = done ? CircleCheck : Circle;
                        const label = t(`setup.${key}` as TranslationKey);

                        return (
                            <li key={key}>
                                <Link
                                    href={HREF[key]}
                                    className="flex h-full items-center gap-2 rounded-xl border border-border p-3 text-sm hover:bg-muted focus-visible:outline-2 focus-visible:outline-ring"
                                >
                                    <Icon
                                        className={`size-5 shrink-0 ${done ? 'text-success-ink' : 'text-muted-foreground'}`}
                                        aria-hidden="true"
                                    />
                                    <span
                                        className={
                                            done ? 'text-muted-foreground' : ''
                                        }
                                    >
                                        {label}
                                        {done && (
                                            <span className="sr-only">
                                                {' '}
                                                ({t('setup.done')})
                                            </span>
                                        )}
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                </ol>
            </section>
        </div>
    );
}
