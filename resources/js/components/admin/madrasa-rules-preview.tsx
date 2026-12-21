import { useState } from 'react';
import { createPortal } from 'react-dom';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { translate, useI18n, type Locale } from '@/lib/i18n';
import type { MadrasaRuleVersion } from './madrasa-rule-editor';

export type RulesBrand = { name: string; logo?: string | null };

export function RulesDocument({ version, language, brand }: {
    version: MadrasaRuleVersion;
    language: Locale;
    brand: RulesBrand;
}) {
    const label = (key: 'rules.version' | 'rules.effectiveDate' | 'rules.missingTranslation' | 'rules.officialFooter' | 'rules.noRules') => translate(language, key);
    const rules = version.rules.filter((rule) => rule.is_active).sort((a, b) => a.rule_number - b.rule_number);
    return (
        <article lang={language} dir={language === 'en' ? 'ltr' : 'rtl'} className="bg-white p-5 text-[#24202a] sm:p-8" style={{ fontFamily: language === 'ur' ? '"Noto Nastaliq Urdu", serif' : language === 'ar' ? '"Noto Naskh Arabic", serif' : 'Arial, sans-serif', lineHeight: language === 'ur' ? 2.3 : 1.7 }}>
            <header className="mb-6 border-b-2 border-[#592c62] pb-5 text-center">
                {brand.logo && <img src={brand.logo} alt="" className="mx-auto mb-2 size-14 object-contain" />}
                <p className="text-lg font-bold text-[#592c62]">{brand.name}</p>
                <h2 className="mt-2 text-xl font-bold">{version.title}</h2>
                <p className="text-sm">{label('rules.version')} {version.version_number}</p>
                {version.effective_date && <p className="text-sm">{label('rules.effectiveDate')} {version.effective_date}</p>}
            </header>
            {rules.length === 0 && <p>{label('rules.noRules')}</p>}
            <ol className="space-y-4">
                {rules.map((rule) => (
                    <li key={rule.id} className="break-inside-avoid border-b border-[#e8dfd3] pb-3">
                        <div className="flex gap-3">
                            <span className="shrink-0 font-bold">{rule.rule_number}.</span>
                            <div className="min-w-0">
                                {rule.title && <p className="font-bold">{rule.title}</p>}
                                <p className="whitespace-pre-wrap [overflow-wrap:anywhere]">{rule[`content_${language}`] || label('rules.missingTranslation')}</p>
                            </div>
                        </div>
                    </li>
                ))}
            </ol>
            <footer className="mt-8 border-t border-[#592c62] pt-3 text-center text-sm text-[#592c62]">{label('rules.officialFooter')}</footer>
        </article>
    );
}

export function MadrasaRulesPreview({ version, brand, onClose }: {
    version: MadrasaRuleVersion;
    brand: RulesBrand;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const [language, setLanguage] = useState<Locale>('ur');
    return (
        <>
            <Dialog open onOpenChange={(open) => { if (!open) onClose(); }}>
                <DialogContent className="max-h-[90dvh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>{t('rules.preview')}</DialogTitle>
                        <DialogDescription>{t('rules.previewDescription')}</DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-wrap gap-2">
                        {(['ur', 'en', 'ar'] as const).map((lang) => <Button key={lang} variant={language === lang ? 'default' : 'outline'} aria-pressed={language === lang} onClick={() => setLanguage(lang)}>{t(`rules.language.${lang}`)}</Button>)}
                        <Button variant="outline" onClick={() => window.print()}><Printer />{t('rules.print')}</Button>
                    </div>
                    <div className="overflow-hidden rounded-lg border"><RulesDocument version={version} language={language} brand={brand} /></div>
                </DialogContent>
            </Dialog>
            {createPortal(<div data-rules-print className="hidden">
                <RulesDocument version={version} language={language} brand={brand} />
            </div>, document.body)}
            <style>{`@media print {
                @page { size: A4 portrait; margin: 18mm; }
                body > :not([data-rules-print]) { display: none !important; }
                [data-rules-print] { display: block !important; width: 100%; }
                [data-rules-print] li { break-inside: avoid; }
            }`}</style>
        </>
    );
}
