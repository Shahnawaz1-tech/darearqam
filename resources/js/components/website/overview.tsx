import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, MessageSquare, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { WebsiteSwitch, type Website } from '@/components/admin/website-switch';
import { ConfirmDialog, useSave } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index as inquiries } from '@/routes/admin/contact-inquiries';
import { index, starter } from '@/routes/admin/homepage';
import { edit as madrasaProfile } from '@/routes/admin/settings';
import { sectionLink, StatePill } from './list-panels';
import type { SectionState, Step } from './types';
import { useCodeName } from './words';

/** What visitors see now, and what the website still needs. */
export function Overview({
    website,
    steps,
    sections,
    newMessages,
}: {
    website: Website;
    steps: Step[];
    sections: SectionState[];
    newMessages: number;
}) {
    const { t, n } = useI18n();
    const codeName = useCodeName();
    const { processing, options } = useSave();
    const [asking, setAsking] = useState(false);
    const done = steps.filter((step) => step.done).length;
    // What is missing comes first; what is done needs nobody.
    const ordered = [...steps].sort((a, b) => Number(a.done) - Number(b.done));

    return (
        <div className="space-y-5">
            {newMessages > 0 && (
                <Link
                    href={inquiries.url()}
                    className="flex items-center gap-3 rounded-2xl border border-info-border bg-info-soft p-4 text-sm font-medium text-info-ink"
                >
                    <MessageSquare
                        className="size-5 shrink-0"
                        aria-hidden="true"
                    />
                    <span className="min-w-0 flex-1">
                        {t('websiteEditor.newMessages', {
                            count: n(newMessages),
                        })}
                    </span>
                    <ChevronRight
                        className="size-4 rtl:rotate-180"
                        aria-hidden="true"
                    />
                </Link>
            )}

            <WebsiteSwitch website={website} />

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <section aria-labelledby="website-steps" className={cardClass}>
                    <h2 id="website-steps" className="font-semibold">
                        {t(
                            done === steps.length
                                ? 'websiteEditor.stepsDone'
                                : 'websiteEditor.steps',
                        )}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('websiteEditor.stepsCount', {
                            done: n(done),
                            total: n(steps.length),
                        })}
                    </p>
                    <div
                        aria-hidden="true"
                        className="mt-3 h-2 overflow-hidden rounded-full bg-subtle-strong"
                    >
                        <div
                            className="h-full rounded-full bg-spring-green"
                            style={{ width: `${(done / steps.length) * 100}%` }}
                        />
                    </div>
                    <ul className="mt-4 space-y-1">
                        {ordered.map((step) => (
                            <li key={step.key}>
                                <Link
                                    href={
                                        step.key === 'logo'
                                            ? madrasaProfile.url()
                                            : index.url({
                                                  query: { tab: step.key },
                                              })
                                    }
                                    className="flex items-center gap-3 rounded-lg px-2 py-2 text-sm outline-none hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <span
                                        className={`flex size-5 shrink-0 items-center justify-center rounded-full border ${step.done ? 'border-success-border bg-success-soft text-success-ink' : 'border-border-strong'}`}
                                    >
                                        {step.done && (
                                            <Check
                                                className="size-3.5"
                                                aria-label={t(
                                                    'websiteEditor.stepDone',
                                                )}
                                            />
                                        )}
                                    </span>
                                    <span
                                        className={`min-w-0 flex-1 ${step.done ? 'text-muted-foreground' : 'font-medium'}`}
                                    >
                                        {t(
                                            `websiteEditor.step.${step.key}` as TranslationKey,
                                        )}
                                    </span>
                                    <ChevronRight
                                        className="size-4 text-muted-foreground rtl:rotate-180"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {done < steps.length && (
                        <div className="mt-4 border-t border-border pt-4">
                            <Button
                                variant="outline"
                                onClick={() => setAsking(true)}
                            >
                                <Sparkles aria-hidden="true" />
                                {t('homepage.addStarterContent')}
                            </Button>
                            <p className="mt-2 text-xs text-muted-foreground">
                                {t('websiteEditor.starterHint')}
                            </p>
                        </div>
                    )}
                </section>

                <section
                    aria-labelledby="website-sections"
                    className={cardClass}
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="website-sections" className="font-semibold">
                            {t('websiteEditor.homeNow')}
                        </h2>
                        <Link
                            href={index.url({ query: { tab: 'sections' } })}
                            className="text-sm font-medium text-brand-ink underline underline-offset-4"
                        >
                            {t('websiteEditor.changeOrder')}
                        </Link>
                    </div>
                    <ol className="mt-3 divide-y divide-border">
                        {sections.map((section) => {
                            const link = sectionLink(section);
                            const row = (
                                <>
                                    <span className="min-w-0 flex-1">
                                        {codeName(section.key)}
                                    </span>
                                    {section.live !== null &&
                                        section.live > 0 && (
                                            <span className="text-xs text-muted-foreground">
                                                {n(section.live)}
                                            </span>
                                        )}
                                    <StatePill state={section.state} />
                                </>
                            );
                            const style =
                                'flex items-center gap-3 px-2 py-2 text-sm';

                            return (
                                <li key={section.key}>
                                    {link ? (
                                        <Link
                                            href={link}
                                            className={`${style} outline-none hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring`}
                                        >
                                            {row}
                                        </Link>
                                    ) : (
                                        <span className={style}>{row}</span>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                </section>
            </div>

            {asking && (
                <ConfirmDialog
                    title={t('homepage.addStarterContent')}
                    text={t('websiteEditor.starterAsk')}
                    action={t('homepage.addStarterContent')}
                    destructive={false}
                    processing={processing}
                    onClose={() => setAsking(false)}
                    onConfirm={() =>
                        router.post(
                            starter.url(),
                            {},
                            options(() => setAsking(false)),
                        )
                    }
                />
            )}
        </div>
    );
}
