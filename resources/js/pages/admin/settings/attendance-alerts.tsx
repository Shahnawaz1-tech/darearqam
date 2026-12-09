import { Head, useForm, usePage } from '@inertiajs/react';
import { BellRing, CheckCircle2, MessageCircle, Save, ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Settings = {
    enabled: boolean;
    late_threshold: number;
    absent_threshold: number;
    lookback_days: number;
    whatsapp_enabled: boolean;
    sms_enabled: boolean;
};

type Props = Record<string, unknown> & {
    settings: Settings;
    providers: { whatsapp: boolean; sms: boolean; whatsapp_template: string; whatsapp_language: string };
    recentDeliveries: { id: number; student: string; type: string; date: string; session: string; occurrences: number; status: string; channels: string[]; created_at: string }[];
};

export default function AttendanceAlertsSettings() {
    const { settings, providers, recentDeliveries } = usePage<Props>().props;
    const { data, setData, patch, processing, recentlySuccessful, errors } = useForm(settings);
    const channelError = (errors as Record<string, string | undefined>).channels;

    function save(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        patch('/admin/settings/attendance-alerts', { preserveScroll: true });
    }

    const toggle = (key: 'enabled' | 'whatsapp_enabled' | 'sms_enabled', title: string, detail: string) => (
        <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-border p-4">
            <input type="checkbox" checked={data[key]} onChange={(event) => setData(key, event.target.checked)} className="mt-1 size-4 accent-brand" />
            <span><span className="block text-sm font-semibold">{title}</span><span className="mt-1 block text-xs text-muted-foreground">{detail}</span></span>
        </label>
    );

    return (
        <>
            <Head title="Attendance alerts" />
            <main className="min-h-screen bg-page p-4 sm:p-7">
                <div className="mx-auto max-w-4xl space-y-6">
                    <header>
                        <div className="flex items-center gap-2 text-brand"><BellRing className="size-5" /><p className="text-sm font-medium">Administration</p></div>
                        <h1 className="mt-1 text-2xl font-semibold text-brand-ink">Attendance alerts</h1>
                        <p className="mt-1 text-sm text-foreground-tertiary">Choose when repeated late or absent records should notify parents.</p>
                    </header>

                    <form onSubmit={save} className="space-y-5">
                        <section className="space-y-3 rounded-2xl border border-border bg-card p-4 sm:p-6">
                            <h2 className="font-semibold">Alert rules</h2>
                            {toggle('enabled', 'Enable parent attendance alerts', 'Alerts are evaluated after morning or evening attendance is saved.')}
                            <div className="grid gap-4 sm:grid-cols-3">
                                <label className="grid gap-1.5 text-sm font-medium">Late threshold
                                    <Input type="number" min={2} max={20} value={data.late_threshold} onChange={(event) => setData('late_threshold', Number(event.target.value))} />
                                    <span className="text-xs font-normal text-muted-foreground">Late sessions within the selected window.</span>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">Absent threshold
                                    <Input type="number" min={2} max={20} value={data.absent_threshold} onChange={(event) => setData('absent_threshold', Number(event.target.value))} />
                                    <span className="text-xs font-normal text-muted-foreground">Absent sessions within the selected window.</span>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">Look-back window (days)
                                    <Input type="number" min={1} max={90} value={data.lookback_days} onChange={(event) => setData('lookback_days', Number(event.target.value))} />
                                    <span className="text-xs font-normal text-muted-foreground">Counts morning and evening records.</span>
                                </label>
                            </div>
                        </section>

                        <section className="space-y-3 rounded-2xl border border-border bg-card p-4 sm:p-6">
                            <div><h2 className="font-semibold">Parent message channels</h2><p className="mt-1 text-sm text-muted-foreground">A guardian must have opted in on the student record.</p></div>
                            {toggle('whatsapp_enabled', 'WhatsApp Cloud API', providers.whatsapp ? `Configured · template ${providers.whatsapp_template} (${providers.whatsapp_language})` : 'Not configured · add WhatsApp credentials to the server .env file.')}
                            {toggle('sms_enabled', 'Twilio SMS', providers.sms ? 'Configured · messages will use your Twilio sender.' : 'Not configured · add Twilio credentials to the server .env file.')}
                            <p className="flex gap-2 rounded-lg bg-muted p-3 text-xs text-muted-foreground"><MessageCircle className="size-4 shrink-0" />WhatsApp requires an approved utility template with seven text placeholders, in this order: guardian, student, alert type, session, date, occurrence count and day window.</p>
                            {(channelError || errors.whatsapp_enabled || errors.sms_enabled) && <p role="alert" className="text-sm text-danger-ink">{channelError || errors.whatsapp_enabled || errors.sms_enabled}</p>}
                        </section>

                        <aside className="flex gap-3 rounded-xl border border-warning-border bg-warning-soft p-4 text-sm text-warning-ink">
                            <ShieldAlert className="size-5 shrink-0" />
                            <p>Delivery runs through the queue worker. Set <code>QUEUE_CONNECTION=database</code> and keep <code>php artisan queue:work</code> running in production.</p>
                        </aside>

                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end">
                            {recentlySuccessful && <span className="inline-flex items-center gap-2 text-sm text-success-ink"><CheckCircle2 className="size-4" />Settings saved</span>}
                            <Button type="submit" disabled={processing} className="w-full sm:w-auto"><Save className="size-4" />{processing ? 'Saving…' : 'Save alert settings'}</Button>
                        </div>
                    </form>

                    <section className="overflow-hidden rounded-2xl border border-border bg-card">
                        <div className="border-b border-border p-4 sm:px-6"><h2 className="font-semibold">Recent alert deliveries</h2><p className="mt-1 text-sm text-muted-foreground">Latest queued messages and provider results.</p></div>
                        {recentDeliveries.length === 0 ? <p className="p-5 text-sm text-muted-foreground">No repeated attendance alerts have been triggered.</p> : <div className="divide-y divide-border">
                            {recentDeliveries.map((delivery) => <div key={delivery.id} className="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div><p className="text-sm font-semibold">{delivery.student} · <span className="capitalize">{delivery.type}</span></p><p className="text-xs text-muted-foreground">{delivery.date} · {delivery.session} · {delivery.occurrences} occurrences · {delivery.channels.join(', ') || 'No channel response'}</p></div>
                                <span className="w-fit rounded-full bg-muted px-2.5 py-1 text-xs font-semibold capitalize">{delivery.status}</span>
                            </div>)}
                        </div>}
                    </section>
                </div>
            </main>
        </>
    );
}
