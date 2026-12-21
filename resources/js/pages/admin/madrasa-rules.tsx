import { Head, usePage } from '@inertiajs/react';
import { BookOpen, FileText, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/empty-state';
import { StatCard } from '@/components/admin/stat-card';
import { MadrasaRuleEditor, emptyRule, newLocalId, type MadrasaRule, type MadrasaRuleVersion } from '@/components/admin/madrasa-rule-editor';
import { MadrasaRulesPreview } from '@/components/admin/madrasa-rules-preview';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

export default function MadrasaRulesPage({ initialVersions = [] }: { initialVersions?: MadrasaRuleVersion[] }) {
    const { t, dir } = useI18n();
    const { tenancy } = usePage().props;
    const brand = { name: tenancy.current?.name ?? t('brand.name'), logo: tenancy.current?.logo_url };
    const [versions, setVersions] = useState(initialVersions);
    const [editing, setEditing] = useState<MadrasaRuleVersion | null>(null);
    const [preview, setPreview] = useState<MadrasaRuleVersion | null>(null);
    const [removeId, setRemoveId] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [notice, setNotice] = useState(false);

    const create = (source?: MadrasaRuleVersion) => {
        setErrors({});
        setNotice(false);
        setEditing({
            id: newLocalId(), title: source?.title ?? '', description: source?.description ?? '',
            version_number: Math.max(0, ...versions.map((version) => version.version_number)) + 1,
            status: 'draft', effective_date: '', created_at: '',
            rules: source?.rules.map((rule) => ({ ...rule, id: newLocalId() })) ?? [],
        });
    };
    const updateRule = (rule: MadrasaRule) => {
        if (editing) setEditing({ ...editing, rules: editing.rules.map((item) => item.id === rule.id ? rule : item) });
    };
    const move = (index: number, direction: -1 | 1) => {
        if (!editing) return;
        const rules = [...editing.rules];
        const other = index + direction;
        if (other < 0 || other >= rules.length) return;
        [rules[index], rules[other]] = [rules[other], rules[index]];
        setEditing({ ...editing, rules: rules.map((rule, i) => ({ ...rule, rule_number: i + 1 })) });
    };
    const save = () => {
        if (!editing) return;
        const next: Record<string, string> = {};
        if (!editing.title.trim()) next.title = t('rules.titleRequired');
        const numbers = new Set<number>();
        for (const rule of editing.rules) {
            if (!Number.isInteger(rule.rule_number) || rule.rule_number < 1 || numbers.has(rule.rule_number)) next[`${rule.id}.number`] = t('rules.numberError');
            numbers.add(rule.rule_number);
            if (!rule.content_ur.trim()) next[`${rule.id}.ur`] = t('rules.urduRequired');
        }
        setErrors(next);
        if (Object.keys(next).length) return;
        setVersions((current) => [...current.filter((version) => version.id !== editing.id), editing]);
        setEditing(null);
        setNotice(true);
    };
    const statusLabel = (status: MadrasaRuleVersion['status']) => t(`rules.status.${status}`);

    return (
        <main dir={dir} className="min-w-0 space-y-6 p-4 sm:p-6">
            <Head title={t('rules.heading')} />
            <header className="flex flex-wrap items-start justify-between gap-4">
                <div><h1 className="text-2xl font-bold text-foreground sm:text-3xl">{t('rules.heading')}</h1><p className="mt-1 text-sm text-muted-foreground">{t('rules.description')}</p></div>
                <Button onClick={() => create()}><Plus />{t('rules.newVersion')}</Button>
            </header>
            <p className="rounded-lg border border-border bg-card p-3 text-sm text-muted-foreground">{t('rules.localNotice')}</p>
            {notice && <p role="status" className="text-sm text-success-ink">{t('rules.localSaved')}</p>}
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard icon={BookOpen} label={t('rules.totalVersions')} value={versions.length} />
                <StatCard icon={FileText} label={t('rules.currentPublished')} value={versions.find((v) => v.status === 'published')?.version_number ?? '—'} tone="success" />
                <StatCard icon={Pencil} label={t('rules.draftVersions')} value={versions.filter((v) => v.status === 'draft').length} />
                <StatCard icon={FileText} label={t('rules.archivedVersions')} value={versions.filter((v) => v.status === 'archived').length} tone="iris" />
            </div>
            {versions.length === 0 ? <EmptyState icon={BookOpen} title={t('rules.empty')} description={t('rules.emptyDescription')} /> : (
                <div className="space-y-3">
                    {versions.map((version) => <section key={version.id} className="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                        <div className="min-w-0"><h2 className="break-words font-semibold">{version.title}</h2><p className="text-sm text-muted-foreground">{t('rules.version')} {version.version_number} · {statusLabel(version.status)} · {version.rules.length} {t('rules.rule')}</p>
                            {version.effective_date && <p className="text-sm text-muted-foreground">{t('rules.effectiveDate')} {version.effective_date}</p>}
                            {version.created_at && <p className="text-sm text-muted-foreground">{t('rules.createdAt')} {version.created_at}</p>}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={() => setPreview(version)}>{t('rules.preview')}</Button>
                            {version.status === 'draft' ? <Button variant="outline" onClick={() => { setErrors({}); setEditing(version); }}>{t('rules.edit')}</Button> : <Button variant="outline" onClick={() => create(version)}>{t('rules.copyDraft')}</Button>}
                        </div>
                    </section>)}
                </div>
            )}
            <Dialog open={!!editing} onOpenChange={(open) => { if (!open) setEditing(null); }}>
                <DialogContent className="max-h-[92dvh] min-w-0 gap-4 overflow-y-auto p-4 sm:max-w-3xl sm:p-6">
                    <DialogHeader className="pe-8"><DialogTitle>{t('rules.editDraft')}</DialogTitle><DialogDescription>{t('rules.emptyDescription')}</DialogDescription></DialogHeader>
                    {editing && <div dir={dir} className="min-w-0 space-y-5">
                        <section className="grid min-w-0 gap-4 rounded-xl border border-border bg-muted/30 p-4 sm:grid-cols-2">
                        <div className="space-y-2"><label htmlFor="rules-title">{t('rules.documentTitle')}</label>
                            <Input id="rules-title" value={editing.title} aria-invalid={!!errors.title} onChange={(event) => setEditing({ ...editing, title: event.target.value })} />
                            {errors.title && <p className="text-sm text-destructive">{errors.title}</p>}
                        </div>
                        <div className="space-y-2"><label htmlFor="rules-description">{t('rules.descriptionLabel')}</label><Input id="rules-description" value={editing.description} onChange={(event) => setEditing({ ...editing, description: event.target.value })} /></div>
                        <div className="space-y-2"><label htmlFor="rules-date">{t('rules.effectiveDate')}</label><Input id="rules-date" type="date" value={editing.effective_date} onChange={(event) => setEditing({ ...editing, effective_date: event.target.value })} /></div>
                        </section>
                        <section className="space-y-4">
                        {editing.rules.map((rule, index) => <MadrasaRuleEditor key={rule.id} rule={rule} index={index} total={editing.rules.length} errors={{ number: errors[`${rule.id}.number`], ur: errors[`${rule.id}.ur`] }} onChange={updateRule} onMove={(direction) => move(index, direction)} onRemove={() => setRemoveId(rule.id)} />)}
                        <Button variant="outline" onClick={() => setEditing({ ...editing, rules: [...editing.rules, emptyRule(Math.max(0, ...editing.rules.map((rule) => rule.rule_number)) + 1)] })}><Plus />{t('rules.addRule')}</Button>
                        </section>
                    </div>}
                    <DialogFooter className="sticky bottom-0 border-t border-border bg-background py-2 sm:flex-row [&>button]:min-h-11"><Button variant="outline" onClick={() => setEditing(null)}>{t('rules.cancel')}</Button><Button onClick={save}>{t('rules.saveLocal')}</Button></DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={!!removeId} onOpenChange={(open) => { if (!open) setRemoveId(null); }}>
                <DialogContent><DialogHeader><DialogTitle>{t('rules.removeRule')}</DialogTitle><DialogDescription>{t('rules.confirmRemove')}</DialogDescription></DialogHeader>
                    <DialogFooter><Button variant="outline" onClick={() => setRemoveId(null)}>{t('rules.cancel')}</Button><Button variant="destructive" onClick={() => { if (editing) setEditing({ ...editing, rules: editing.rules.filter((rule) => rule.id !== removeId) }); setRemoveId(null); }}>{t('rules.removeRule')}</Button></DialogFooter>
                </DialogContent>
            </Dialog>
            {preview && <MadrasaRulesPreview version={preview} brand={brand} onClose={() => setPreview(null)} />}
        </main>
    );
}
