import { Head, Link, router } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Check, FormSection, useQuestion } from '@/components/academics/form';
import { AttendancePage } from '@/components/attendance/shared';
import { Field, formatDateTime, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Stat, Stats } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { WhatsAppTestPanel, type TestMessage } from '@/components/admin/whatsapp-test-panel';

const URL = '/admin/settings/whatsapp';
const KINDS = ['alert', 'notice', 'report'] as const;
const TEMPLATE_EXAMPLES = {
    alert: 'attendance_alert',
    notice: 'madrasa_notice',
    report: 'attendance_report',
};
type Kind = (typeof KINDS)[number];

type Settings = {
    enabled: boolean;
    phone_number_id: string;
    report_document: boolean;
    /** The secrets themselves never come to the page. */
    has_token: boolean;
    has_secret: boolean;
} & Record<`${Kind}_template` | `${Kind}_language`, string>;

type Props = {
    testRequestId: string;
    testMessages: TestMessage[];
    settings: Settings;
    status: {
        /** Whose number messages go out with now. */
        account: 'none' | 'own' | 'server';
        ready: Record<Kind, boolean>;
        checked: {
            ok: boolean;
            detail: string;
            number: string | null;
            name: string | null;
            at: string;
        } | null;
        alerts_on: boolean;
    };
    callback: { url: string; verify_token: string; works: boolean } | null;
    sent: { total: number; delivered: number; read: number; failed: number };
};

/**
 * Texts to hand in at Meta for approval, in the language of the template. The
 * madrasa may word them differently, but the numbers keep their meaning: the
 * app fills them in this order.
 */
const TEXTS: Record<'en' | 'ur' | 'ar', Record<Kind, string>> = {
    en: {
        alert: 'Assalamu Alaikum,\n\nYour child {{1}}, studying in {{2}} – {{3}}, was marked {{4}} on {{5}} during {{6}}.\n\nIf your child is on approved leave, please ignore this notification.\n\n{{7}} – automatic message',
        notice: 'Assalamu Alaikum,\n\nA message from {{1}}:\n{{2}}\n\nThank you.',
        report: 'Assalamu Alaikum,\n\nAttendance report from {{1}}:\n{{2}}\n\nThank you.',
    },
    ur: {
        alert: 'السلام علیکم،\n\nآپ کے بچے {{1}} (درجہ {{2}} – {{3}}) کی حاضری {{5}} کو {{6}} میں یہ لکھی گئی: {{4}}۔\n\nاگر چھٹی منظور ہو چکی ہے تو اس پیغام کو نظر انداز کریں۔\n\n{{7}} – خودکار پیغام',
        notice: 'السلام علیکم،\n\n{{1}} کی طرف سے پیغام:\n{{2}}\n\nجزاک اللہ۔',
        report: 'السلام علیکم،\n\n{{1}} کی طرف سے حاضری کی رپورٹ:\n{{2}}\n\nجزاک اللہ۔',
    },
    ar: {
        alert: 'السلام عليكم،\n\nسُجِّل حضور ابنكم {{1}} (الصف {{2}} – {{3}}) يوم {{5}} في {{6}} كما يلي: {{4}}.\n\nإذا كانت الإجازة معتمدة فنرجو تجاهل هذه الرسالة.\n\n{{7}} – رسالة آلية',
        notice: 'السلام عليكم،\n\nرسالة من {{1}}:\n{{2}}\n\nشكرًا لكم.',
        report: 'السلام عليكم،\n\nتقرير الحضور من {{1}}:\n{{2}}\n\nشكرًا لكم.',
    },
};
const textOf = (kind: Kind, language: string) =>
    TEXTS[
        language.slice(0, 2) === 'ur'
            ? 'ur'
            : language.slice(0, 2) === 'ar'
              ? 'ar'
              : 'en'
    ][kind];

/** The WhatsApp Business account of the madrasa: its number, keys and templates, and whether it works. */
export default function WhatsAppSettings({
    testRequestId,
    testMessages,
    settings,
    status,
    callback,
    sent,
}: Props) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const [form, setForm] = useState({
        enabled: settings.enabled,
        phone_number_id: settings.phone_number_id,
        access_token: '',
        app_secret: '',
        alert_template: settings.alert_template,
        alert_language: settings.alert_language,
        notice_template: settings.notice_template,
        notice_language: settings.notice_language,
        report_template: settings.report_template,
        report_language: settings.report_language,
        report_document: settings.report_document,
    });
    const [templateErrors, setTemplateErrors] = useState<Record<string, string>>({});
    const set = (change: Partial<typeof form>) => {
        setTemplateErrors({});
        setForm((current) => ({ ...current, ...change }));
    };

    function save(event: FormEvent) {
        event.preventDefault();
        if (processing) return;
        const invalid: Record<string, string> = {};
        for (const kind of KINDS) {
            const name = form[`${kind}_template`];
            const language = form[`${kind}_language`];
            if ((!name && kind === 'alert' && form.enabled) || (name && !/^[a-z0-9_]+$/.test(name))) {
                invalid[`${kind}_template`] = t('whatsappSettings.templateNameError');
            }
            if (!/^[a-z]{2,3}(_[A-Za-z]{2,4})?$/.test(language)) {
                invalid[`${kind}_language`] = t('whatsappSettings.languageError');
            }
        }
        if (Object.keys(invalid).length) {
            setTemplateErrors(invalid);
            return;
        }
        router.put(
            URL,
            form,
            // The keys are saved now and leave the screen.
            options(() => set({ access_token: '', app_secret: '' })),
        );
    }

    const secret = (name: 'access_token' | 'app_secret', isSaved: boolean) => (
        <Field
            label={t(`whatsappSettings.${name}`)}
            hint={t(
                isSaved
                    ? 'whatsappSettings.secretSaved'
                    : `whatsappSettings.hint.${name}`,
            )}
            error={errors[name]}
        >
            <input
                type="password"
                dir="ltr"
                autoComplete="off"
                className={`${inputClass} text-start`}
                placeholder={isSaved ? '••••••••••••' : ''}
                value={form[name]}
                onChange={(event) => set({ [name]: event.target.value.trim() })}
            />
        </Field>
    );

    return (
        <AttendancePage
            title={t('whatsappSettings.title')}
            hint={t('whatsappSettings.intro')}
            actions={
                <Button asChild variant="outline">
                    <Link href="/admin/settings/attendance-alerts">
                        {t('nav.attendanceAlerts')}
                    </Link>
                </Button>
            }
        >
            <Head title={t('whatsappSettings.title')} />
            <Panel
                title={t('whatsappSettings.state')}
                actions={
                    status.account !== 'none' && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={processing}
                            onClick={() =>
                                router.post(`${URL}/check`, {}, options())
                            }
                        >
                            {t('whatsappSettings.check')}
                        </Button>
                    )
                }
            >
                <div className="grid gap-3 text-sm">
                    <p className="flex flex-wrap items-center gap-2">
                        <Pill
                            tone={
                                status.account === 'none'
                                    ? 'bad'
                                    : status.checked && !status.checked.ok
                                      ? 'wait'
                                      : 'good'
                            }
                        >
                            {t(`whatsappSettings.account.${status.account}`)}
                        </Pill>
                        <span className="text-muted-foreground">
                            {t(
                                `whatsappSettings.accountHint.${status.account}`,
                            )}
                        </span>
                    </p>
                    {errors.check && (
                        <p role="alert" className="text-destructive">
                            {errors.check}
                        </p>
                    )}
                    {status.checked && (
                        <p className="text-muted-foreground">
                            {status.checked.ok ? (
                                <>
                                    {t('whatsappSettings.connected')}{' '}
                                    <bdi className="font-medium text-foreground">
                                        {[
                                            status.checked.name,
                                            status.checked.number,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </bdi>
                                </>
                            ) : (
                                t('whatsappSettings.notConnected')
                            )}{' '}
                            ({formatDateTime(status.checked.at, locale)})
                        </p>
                    )}
                    <ul className="flex flex-wrap gap-2">
                        {KINDS.map((kind) => (
                            <li key={kind}>
                                <Pill
                                    tone={status.ready[kind] ? 'good' : 'quiet'}
                                >
                                    {t(`whatsappSettings.kind.${kind}`)}:{' '}
                                    {t(
                                        status.ready[kind]
                                            ? 'whatsappSettings.ready'
                                            : 'whatsappSettings.notReady',
                                    )}
                                </Pill>
                            </li>
                        ))}
                    </ul>
                    {!status.alerts_on && (
                        <p className="rounded-lg bg-warning-soft p-3 text-warning-ink">
                            {t('whatsappSettings.channelOff')}{' '}
                            <Link
                                href="/admin/settings/attendance-alerts"
                                className="font-semibold underline underline-offset-4"
                            >
                                {t('nav.attendanceAlerts')}
                            </Link>
                        </p>
                    )}
                </div>
            </Panel>
            <Stats>
                <Stat
                    label={t('whatsappSettings.sent')}
                    value={n(sent.total)}
                    hint={t('whatsappSettings.last30')}
                />
                <Stat
                    label={t('whatsappSettings.delivered')}
                    value={n(sent.delivered)}
                    hint={
                        callback?.works
                            ? undefined
                            : t('whatsappSettings.needsCallback')
                    }
                />
                <Stat label={t('whatsappSettings.read')} value={n(sent.read)} />
                <Stat
                    label={t('whatsappSettings.failed')}
                    value={n(sent.failed)}
                    tone={sent.failed > 0 ? 'bad' : 'plain'}
                />
            </Stats>
            <form className="grid gap-4" onSubmit={save}>
                <FormSection
                    title={t('whatsappSettings.own')}
                    hint={t('whatsappSettings.ownHint')}
                >
                    <Check
                        label={t('whatsappSettings.enabled')}
                        hint={t('whatsappSettings.enabledHint')}
                        checked={form.enabled}
                        onChange={(enabled) => set({ enabled })}
                        error={errors.enabled}
                    />
                    <Field
                        label={t('whatsappSettings.phone_number_id')}
                        hint={t('whatsappSettings.hint.phone_number_id')}
                        error={errors.phone_number_id}
                    >
                        <input
                            inputMode="numeric"
                            dir="ltr"
                            autoComplete="off"
                            required={form.enabled}
                            className={`${inputClass} text-start`}
                            value={form.phone_number_id}
                            onChange={(event) =>
                                set({
                                    phone_number_id: event.target.value.trim(),
                                })
                            }
                        />
                    </Field>
                    {secret('access_token', settings.has_token)}
                    {secret('app_secret', settings.has_secret)}
                </FormSection>
                <FormSection
                    title={t('whatsappSettings.templates')}
                    hint={t('whatsappSettings.templatesHint')}
                >
                    {KINDS.map((kind) => (
                        <div
                            key={kind}
                            className="col-span-full grid gap-3 rounded-xl border border-border p-3 sm:grid-cols-[2fr_1fr]"
                        >
                            <Field
                                label={t(`whatsappSettings.kind.${kind}`)}
                                hint={`${t(`whatsappSettings.kindHint.${kind}`)} ${t('whatsappSettings.templateNameError')}`}
                                error={templateErrors[`${kind}_template`] || errors[`${kind}_template`]}
                            >
                                <input
                                    dir="ltr"
                                    autoComplete="off"
                                    placeholder={TEMPLATE_EXAMPLES[kind]}
                                    aria-invalid={Boolean(templateErrors[`${kind}_template`] || errors[`${kind}_template`])}
                                    className={`${inputClass} text-start`}
                                    value={form[`${kind}_template`]}
                                    onChange={(event) =>
                                        set({
                                            [`${kind}_template`]:
                                                event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('whatsappSettings.language')}
                                hint={t('whatsappSettings.languageHint')}
                                error={templateErrors[`${kind}_language`] || errors[`${kind}_language`]}
                            >
                                <input
                                    dir="ltr"
                                    required
                                    autoComplete="off"
                                    className={`${inputClass} text-start`}
                                    value={form[`${kind}_language`]}
                                    onChange={(event) =>
                                        set({
                                            [`${kind}_language`]:
                                                event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <CopyLine
                                label={t('whatsappSettings.textForMeta')}
                                value={textOf(kind, form[`${kind}_language`])}
                            />
                            {kind === 'report' && (
                                <Check
                                    label={t(
                                        'whatsappSettings.report_document',
                                    )}
                                    hint={t(
                                        'whatsappSettings.reportDocumentHint',
                                    )}
                                    checked={form.report_document}
                                    onChange={(report_document) =>
                                        set({ report_document })
                                    }
                                    error={errors.report_document}
                                />
                            )}
                        </div>
                    ))}
                </FormSection>
                <div className="flex flex-wrap justify-end gap-2">
                    {settings.has_token && (
                        <Button
                            type="button"
                            variant="outline"
                            className="text-destructive"
                            disabled={processing}
                            onClick={() =>
                                ask({
                                    title: t('whatsappSettings.removeTitle'),
                                    text: t('whatsappSettings.removeText'),
                                    action: t('whatsappSettings.remove'),
                                    url: URL,
                                    method: 'delete',
                                    destructive: true,
                                })
                            }
                        >
                            {t('whatsappSettings.remove')}
                        </Button>
                    )}
                    <Button type="submit" disabled={processing}>
                        {t(
                            processing
                                ? 'classwork.saving'
                                : 'whatsappSettings.save',
                        )}
                    </Button>
                </div>
            </form>
            <WhatsAppTestPanel
                requestId={testRequestId}
                messages={testMessages}
                ready={status.ready.notice}
            />
            <Panel
                title={t('whatsappSettings.callback')}
                hint={t('whatsappSettings.callbackHint')}
            >
                {callback === null ? (
                    <p className="text-sm text-muted-foreground">
                        {t('whatsappSettings.callbackLater')}
                    </p>
                ) : (
                    <div className="grid gap-3">
                        <CopyLine
                            label={t('whatsappSettings.callbackUrl')}
                            value={callback.url}
                        />
                        <CopyLine
                            label={t('whatsappSettings.verifyToken')}
                            value={callback.verify_token}
                        />
                        {!callback.works && (
                            <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                                {t('whatsappSettings.callbackNeeds')}
                            </p>
                        )}
                    </div>
                )}
            </Panel>
            {dialog}
        </AttendancePage>
    );
}

/** Something to paste at Meta. It can also be selected by hand, where copying is not allowed. */
function CopyLine({ label, value }: { label: string; value: string }) {
    const { t } = useI18n();

    async function copy() {
        try {
            await navigator.clipboard.writeText(value);
            toast.success(t('whatsappSettings.copied'));
        } catch {
            toast.error(t('whatsappSettings.copyByHand'));
        }
    }

    return (
        <div className="col-span-full min-w-0">
            <p className="text-xs text-muted-foreground">{label}</p>
            <div className="mt-1 flex items-start gap-2 rounded-lg bg-muted p-2">
                <code
                    dir="auto"
                    className="min-w-0 flex-1 text-xs break-words whitespace-pre-wrap select-all"
                >
                    {value}
                </code>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    className="size-8 shrink-0"
                    aria-label={`${t('whatsappSettings.copy')}: ${label}`}
                    onClick={() => void copy()}
                >
                    <Copy aria-hidden="true" />
                </Button>
            </div>
        </div>
    );
}
