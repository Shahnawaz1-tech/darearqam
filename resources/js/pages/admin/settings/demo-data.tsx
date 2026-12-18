import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Database,
    FlaskConical,
    Loader2,
    RefreshCw,
    ShieldAlert,
    Trash2,
    Users,
    BookOpen,
    CalendarCheck,
    Wallet,
    GraduationCap,
    Clock,
    XCircle,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';

interface DemoStatus {
    has_demo: number;
    students: number;
    classes: number;
    subjects: number;
    attendance: number;
    fees: number;
    exams: number;
    results: number;
    notices: number;
    last_generated: string | null;
}

interface PageProps extends Record<string, unknown> {
    status: DemoStatus;
    isDemoAllowed: boolean;
}

export default function DemoDataPage() {
    const { status, isDemoAllowed } = usePage<PageProps>().props;
    const [showRemoveModal, setShowRemoveModal] = useState(false);
    const [confirmText, setConfirmText] = useState('');

    const generateForm = useForm<{ demo?: string }>({});
    const removeForm = useForm<{ confirmation: string }>({ confirmation: '' });

    const hasDemo = status.has_demo === 1;

    function handleGenerate() {
        generateForm.post('/admin/settings/demo-data/generate', {
            preserveScroll: true,
        });
    }

    function handleRefresh() {
        router.delete('/admin/settings/demo-data', {
            data: { confirmation: 'DELETE' },
            preserveScroll: true,
            onSuccess: () => {
                generateForm.post('/admin/settings/demo-data/generate', {
                    preserveScroll: true,
                });
            },
        });
    }

    function handleRemove() {
        removeForm.setData('confirmation', confirmText);
        removeForm.delete('/admin/settings/demo-data', {
            preserveScroll: true,
            onSuccess: () => {
                setShowRemoveModal(false);
                setConfirmText('');
            },
        });
    }

    const statCards = [
        { label: 'Demo Students', value: status.students, icon: Users, color: 'text-emerald-600' },
        { label: 'Demo Classes', value: status.classes, icon: BookOpen, color: 'text-blue-600' },
        { label: 'Demo Subjects', value: status.subjects, icon: GraduationCap, color: 'text-violet-600' },
        { label: 'Attendance Records', value: status.attendance, icon: CalendarCheck, color: 'text-amber-600' },
        { label: 'Fee Records', value: status.fees, icon: Wallet, color: 'text-rose-600' },
        { label: 'Exam Records', value: status.exams, icon: Database, color: 'text-sky-600' },
    ];

    return (
        <>
            <Head title="Demo Data Management" />

            <main className="min-h-full bg-muted/30 px-4 py-7 sm:px-6 sm:py-9 lg:px-8">
                <div className="mx-auto max-w-4xl space-y-8">

                    {/* Header */}
                    <header className="space-y-3">
                        <div className="inline-flex items-center gap-2 rounded-full border border-primary/15 bg-primary/5 px-3 py-1 text-xs font-semibold tracking-wide text-primary">
                            <FlaskConical className="size-3.5" aria-hidden="true" />
                            DEMO DATA MANAGEMENT
                        </div>
                        <h1 className="text-3xl font-bold tracking-tight text-foreground">
                            Sample Data
                        </h1>
                        <p className="max-w-2xl text-sm leading-6 text-muted-foreground">
                            Generate realistic Madrasa sample data for client presentations. Remove it safely at any time — your real records are never affected.
                        </p>
                    </header>

                    {/* Demo active banner */}
                    {hasDemo && (
                        <div
                            role="alert"
                            className="flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
                        >
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <p className="leading-6">
                                <strong>DEMO DATA ACTIVE</strong> — These records are sample data and can be removed from{' '}
                                <strong>Settings → Demo Data Management</strong>.
                            </p>
                        </div>
                    )}

                    {/* Production warning */}
                    {!isDemoAllowed && (
                        <div className="flex items-start gap-3 rounded-2xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">
                            <ShieldAlert className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <p className="leading-6">
                                Demo data <strong>generation</strong> is disabled in production. Set{' '}
                                <code className="rounded bg-destructive/10 px-1 font-mono text-xs">ALLOW_DEMO_ON_PRODUCTION=true</code>{' '}
                                in <code className="rounded bg-destructive/10 px-1 font-mono text-xs">.env</code> to enable it.
                                Removal is always available.
                            </p>
                        </div>
                    )}

                    {/* Status card */}
                    <section className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7">
                        <div className="mb-5 flex items-center justify-between gap-3">
                            <div className="flex items-center gap-3">
                                <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/8 text-primary">
                                    <Database className="size-5" aria-hidden="true" />
                                </div>
                                <div>
                                    <h2 className="font-semibold text-foreground">Demo Data Status</h2>
                                    <p className="text-sm text-muted-foreground">
                                        {hasDemo ? 'Demo data is currently active' : 'No demo data present'}
                                    </p>
                                </div>
                            </div>
                            <span
                                className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${
                                    hasDemo
                                        ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300'
                                        : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300'
                                }`}
                            >
                                {hasDemo ? (
                                    <><AlertTriangle className="size-3" />Active</>
                                ) : (
                                    <><CheckCircle2 className="size-3" />Clean</>
                                )}
                            </span>
                        </div>

                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {statCards.map(({ label, value, icon: Icon, color }) => (
                                <div
                                    key={label}
                                    className="flex items-center gap-3 rounded-xl border border-border bg-muted/40 px-4 py-3"
                                >
                                    <Icon className={`size-5 shrink-0 ${color}`} aria-hidden="true" />
                                    <div>
                                        <p className="text-lg font-bold text-foreground">{value}</p>
                                        <p className="text-xs text-muted-foreground">{label}</p>
                                    </div>
                                </div>
                            ))}
                        </div>

                        {status.last_generated && (
                            <p className="mt-4 flex items-center gap-1.5 text-xs text-muted-foreground">
                                <Clock className="size-3.5" aria-hidden="true" />
                                Last generated: {new Date(status.last_generated).toLocaleString()}
                            </p>
                        )}
                    </section>

                    {/* Actions */}
                    <section className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7">
                        <h2 className="mb-5 font-semibold text-foreground">Actions</h2>

                        <div className="space-y-4">
                            {/* Generate */}
                            <div className="flex flex-col gap-3 rounded-xl border border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="font-medium text-foreground">Generate Demo Data</p>
                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                        Creates ~50 students, 9 classes, subjects, 30 days of attendance, fees, exams, and notices.
                                    </p>
                                    {generateForm.errors.demo && (
                                        <InputError message={generateForm.errors.demo} className="mt-1" />
                                    )}
                                </div>
                                <Button
                                    onClick={handleGenerate}
                                    disabled={hasDemo || generateForm.processing || !isDemoAllowed}
                                    className="shrink-0"
                                >
                                    {generateForm.processing ? (
                                        <><Loader2 className="size-4 animate-spin" />Generating…</>
                                    ) : (
                                        <><FlaskConical className="size-4" />Generate Demo Data</>
                                    )}
                                </Button>
                            </div>

                            {/* Refresh */}
                            <div className="flex flex-col gap-3 rounded-xl border border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="font-medium text-foreground">Reset &amp; Regenerate</p>
                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                        Removes existing demo data and generates a fresh set. Real data is never touched.
                                    </p>
                                </div>
                                <Button
                                    variant="outline"
                                    onClick={handleRefresh}
                                    disabled={!hasDemo || generateForm.processing || !isDemoAllowed}
                                    className="shrink-0"
                                >
                                    <RefreshCw className="size-4" />
                                    Reset &amp; Regenerate
                                </Button>
                            </div>

                            {/* Remove */}
                            <div className="flex flex-col gap-3 rounded-xl border border-destructive/30 bg-destructive/5 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="font-medium text-foreground">Remove All Demo Data</p>
                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                        Permanently deletes all demo-flagged records. Your real data remains completely safe.
                                    </p>
                                </div>
                                <Button
                                    variant="destructive"
                                    onClick={() => setShowRemoveModal(true)}
                                    disabled={!hasDemo || removeForm.processing}
                                    className="shrink-0"
                                >
                                    <Trash2 className="size-4" />
                                    Remove All Demo Data
                                </Button>
                            </div>
                        </div>
                    </section>
                </div>
            </main>

            {/* Confirmation modal */}
            {showRemoveModal && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="remove-modal-title"
                    className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
                >
                    <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-xl">
                        <div className="mb-4 flex items-start gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-destructive/10 text-destructive">
                                <ShieldAlert className="size-5" aria-hidden="true" />
                            </div>
                            <div>
                                <h3 id="remove-modal-title" className="font-semibold text-foreground">
                                    Remove All Demo Data?
                                </h3>
                                <p className="mt-1 text-sm leading-6 text-muted-foreground">
                                    This will permanently delete all sample students, teachers, attendance, fees, examinations, and related demo records.{' '}
                                    <strong>Your real data will remain safe.</strong>
                                </p>
                            </div>
                        </div>

                        <div className="mb-5 space-y-2">
                            <Label htmlFor="confirm-delete">
                                Type <strong>DELETE</strong> to confirm
                            </Label>
                            <Input
                                id="confirm-delete"
                                value={confirmText}
                                onChange={(e) => setConfirmText(e.target.value)}
                                placeholder="DELETE"
                                autoComplete="off"
                            />
                            {removeForm.errors.confirmation && (
                                <InputError message={removeForm.errors.confirmation} />
                            )}
                        </div>

                        <div className="flex justify-end gap-3">
                            <Button
                                variant="outline"
                                onClick={() => { setShowRemoveModal(false); setConfirmText(''); }}
                                disabled={removeForm.processing}
                            >
                                <XCircle className="size-4" />
                                Cancel
                            </Button>
                            <Button
                                variant="destructive"
                                onClick={handleRemove}
                                disabled={confirmText !== 'DELETE' || removeForm.processing}
                            >
                                {removeForm.processing ? (
                                    <><Loader2 className="size-4 animate-spin" />Removing…</>
                                ) : (
                                    <><Trash2 className="size-4" />Remove Demo Data</>
                                )}
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
