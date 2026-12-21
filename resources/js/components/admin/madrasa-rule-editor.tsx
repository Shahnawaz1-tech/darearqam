import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n, type Locale } from '@/lib/i18n';

export type MadrasaRule = {
    id: string;
    rule_number: number;
    title: string;
    content_ur: string;
    content_en: string;
    content_ar: string;
    is_active: boolean;
};

export type MadrasaRuleVersion = {
    id: string;
    title: string;
    description: string;
    version_number: number;
    status: 'draft' | 'published' | 'archived';
    effective_date: string;
    created_at: string;
    rules: MadrasaRule[];
};

let localId = 0;
export const newLocalId = () => `local-${Date.now()}-${++localId}`;

export const emptyRule = (number: number): MadrasaRule => ({
    id: newLocalId(),
    rule_number: number,
    title: '',
    content_ur: '',
    content_en: '',
    content_ar: '',
    is_active: true,
});

export function MadrasaRuleEditor({
    rule, index, total, errors, onChange, onMove, onRemove,
}: {
    rule: MadrasaRule;
    index: number;
    total: number;
    errors: Record<string, string>;
    onChange: (rule: MadrasaRule) => void;
    onMove: (direction: -1 | 1) => void;
    onRemove: () => void;
}) {
    const { t } = useI18n();
    const [language, setLanguage] = useState<Locale>('ur');
    const contentKey = `content_${language}` as const;
    const fieldId = (field: string) => `${rule.id}-${field}`;

    return (
        <section className="min-w-0 space-y-4 rounded-xl border bg-card p-4 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="font-semibold text-foreground">{t('rules.rule')} {rule.rule_number}</h3>
                <div className="flex gap-1">
                    <Button type="button" variant="outline" size="icon" disabled={index === 0} onClick={() => onMove(-1)} aria-label={t('rules.moveUp')}><ArrowUp /></Button>
                    <Button type="button" variant="outline" size="icon" disabled={index === total - 1} onClick={() => onMove(1)} aria-label={t('rules.moveDown')}><ArrowDown /></Button>
                    <Button type="button" variant="outline" size="icon" onClick={onRemove} aria-label={t('rules.removeRule')}><Trash2 /></Button>
                </div>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                    <label className="text-sm font-medium" htmlFor={fieldId('number')}>{t('rules.number')}</label>
                    <Input id={fieldId('number')} type="number" min={1} value={rule.rule_number || ''} aria-invalid={!!errors.number} onChange={(event) => onChange({ ...rule, rule_number: Number(event.target.value) })} />
                    {errors.number && <p className="text-sm text-destructive">{errors.number}</p>}
                </div>
                <div className="space-y-1.5">
                    <label className="text-sm font-medium" htmlFor={fieldId('title')}>{t('rules.ruleTitle')}</label>
                    <Input id={fieldId('title')} value={rule.title} onChange={(event) => onChange({ ...rule, title: event.target.value })} />
                </div>
            </div>
            <label className="flex min-h-9 items-center gap-2 text-sm">
                <input type="checkbox" checked={rule.is_active} onChange={(event) => onChange({ ...rule, is_active: event.target.checked })} />
                {t('rules.active')}
            </label>
            <div className="flex flex-wrap gap-2" aria-label={t('rules.language')}>
                {(['ur', 'en', 'ar'] as const).map((lang) => (
                    <Button key={lang} type="button" variant={language === lang ? 'default' : 'outline'} aria-pressed={language === lang} onClick={() => setLanguage(lang)}>
                        {t(`rules.language.${lang}`)}
                    </Button>
                ))}
            </div>
            <div className="space-y-1.5">
                <label className="text-sm font-medium" htmlFor={fieldId(contentKey)}>{t(`rules.content.${language}`)}</label>
                <textarea id={fieldId(contentKey)} lang={language} dir={language === 'en' ? 'ltr' : 'rtl'} rows={5} value={rule[contentKey]} aria-invalid={!!errors[language]} className="w-full min-w-0 rounded-md border border-input bg-background p-3 text-base leading-relaxed outline-none focus-visible:ring-2 focus-visible:ring-ring" onChange={(event) => onChange({ ...rule, [contentKey]: event.target.value })} />
                {errors[language] && <p className="text-sm text-destructive">{errors[language]}</p>}
                {language !== 'ur' && errors.ur && <p className="text-sm text-destructive">{errors.ur}</p>}
            </div>
        </section>
    );
}
