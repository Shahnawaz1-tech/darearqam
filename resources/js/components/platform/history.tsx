import { Link } from '@inertiajs/react';
import { formatDateTime } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { useMoney } from '@/components/finance/shared';
import {
    fileSize,
    MB,
    useCountryName,
    type Billing,
} from '@/components/platform/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { show } from '@/routes/platform/madrasas';

type Value = string | number | boolean | null;

export type LogEntry = {
    id: number;
    action: string;
    note: string | null;
    changes: Record<string, [Value, Value]>;
    by: string | null;
    at: string | null;
    /** Only in the list of the whole platform. */
    madrasa?: { id: number; name: string } | null;
};

/** Their labels stand on other pages already. */
const LABELS: Record<string, TranslationKey> = {
    'account.name': 'platform.accounts.name',
    'account.account_title': 'pay.accountTitle',
    'account.account_number': 'pay.accountNumber',
    'account.iban': 'pay.iban',
    'plan.name': 'platform.plans.name',
    'plan.student_limit': 'platform.plans.limitLabel',
    'plan.staff_limit': 'platform.plans.staffLimitLabel',
    'plan.branch_limit': 'platform.plans.branchLimitLabel',
    'plan.storage_limit': 'platform.plans.storageLimitLabel',
    'plan.monthly_price': 'platform.plans.priceLabel',
    'plan.yearly_price': 'platform.plans.yearlyLabel',
    'plan.is_active': 'platform.plans.canChoose',
    'trial.trial_days': 'platform.rules.trialDays',
    'trial.grace_days': 'platform.rules.graceDays',
    'trial.trial_student_limit': 'platform.rules.trialLimit',
    'trial.trial_staff_limit': 'platform.rules.trialStaffLimit',
    'trial.trial_branch_limit': 'platform.rules.trialBranchLimit',
    'trial.trial_storage_limit': 'platform.rules.trialStorageLimit',
    'site.announcement_enabled': 'platform.site.announcementEnabled',
    'site.contact_email': 'platform.site.contactEmail',
    'site.contact_phone': 'platform.site.contactPhone',
    'demo.demo_status': 'platform.field.status',
};

/** Done by the software or on the server's command line, not by someone on a page. */
const BY_ITSELF = [
    'database_own',
    'database_shared',
    'database_failed',
    'records_erased',
    'erase_failed',
    'erased',
    'brought_back',
    'reminded_month',
    'reminded_week',
    'reminded_day',
    'reminded_ended',
    'reminded_read_only',
    'reminded_invoice',
    'reminded_storage',
];

const YES_NO = ['trial', 'logo', 'is_active', 'announcement_enabled'];
const MONEY = ['price', 'monthly_price', 'yearly_price'];
const MEGABYTES = [
    'storage_limit',
    'trial_storage_limit',
    'storage_limit_override',
];

/** The name of a changed field, and how its old and new value are written. */
function useWords() {
    const { t, locale } = useI18n();
    const money = useMoney();
    const countryName = useCountryName();

    return {
        field(action: string, key: string): string {
            const part = action.split('_')[0];
            // A text of the website is kept in each language.
            const [field, language] = key.split('.');
            const name = t(
                LABELS[`${part}.${field}`] ??
                    ((part === 'site'
                        ? `platform.site.${field}`
                        : `platform.field.${field}`) as TranslationKey),
            );

            return language
                ? `${name} (${new Intl.DisplayNames([locale, 'en'], { type: 'language' }).of(language)})`
                : name;
        },
        value(key: string, value: Value): string {
            if (YES_NO.includes(key))
                return t(value ? 'platform.yes' : 'platform.no');
            if (value === null || value === '') return t('platform.none');
            if (MONEY.includes(key)) return money(Number(value));
            if (MEGABYTES.includes(key))
                return fileSize(Number(value) * MB, locale);
            if (key === 'access_ends_on')
                return formatDate(String(value), locale);
            if (key === 'country') return countryName(String(value)) ?? '';
            if (key === 'billing')
                return t(`platform.billing.${String(value) as Billing}`);
            if (key === 'status')
                return t(`platform.state.${String(value)}` as TranslationKey);
            if (key === 'demo_status')
                return t(
                    `platform.demo.status.${String(value)}` as TranslationKey,
                );
            if (key === 'platform_role')
                return t(`platform.role.${String(value)}` as TranslationKey);

            return String(value);
        },
    };
}

/** What was done, by whom and when, the newest first. */
export function LogList({ entries }: { entries: LogEntry[] }) {
    const { t, locale } = useI18n();
    const words = useWords();

    return (
        <ol className="divide-y divide-border">
            {entries.map((entry) => (
                <li key={entry.id} className="py-3 text-sm break-words">
                    <p className="font-medium">
                        {t(`platform.log.${entry.action}` as TranslationKey)}
                        {entry.madrasa && (
                            <>
                                {' · '}
                                <Link
                                    href={show(entry.madrasa.id)}
                                    className="text-brand-ink underline-offset-2 hover:underline focus-visible:underline"
                                >
                                    <bdi>{entry.madrasa.name}</bdi>
                                </Link>
                            </>
                        )}
                    </p>
                    {/* Which modules the website shows is a list of short codes, so only the change itself is told. */}
                    {Object.entries(entry.changes).map(
                        ([key, [before, after]]) => (
                            <p key={key}>
                                {key === 'features'
                                    ? words.field(entry.action, key)
                                    : t('platform.changed', {
                                          field: words.field(entry.action, key),
                                          before: words.value(key, before),
                                          after: words.value(key, after),
                                      })}
                            </p>
                        ),
                    )}
                    {entry.note && (
                        <p>
                            <bdi>
                                {/* A reminder notes the last day it was about. */}
                                {/^\d{4}-\d{2}-\d{2}$/.test(entry.note)
                                    ? formatDate(entry.note, locale)
                                    : entry.note}
                            </bdi>
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        <bdi>
                            {entry.by ??
                                t(
                                    BY_ITSELF.includes(entry.action)
                                        ? 'platform.bySystem'
                                        : 'platform.removedUser',
                                )}
                        </bdi>
                        {entry.at && ` · ${formatDateTime(entry.at, locale)}`}
                    </p>
                </li>
            ))}
        </ol>
    );
}
