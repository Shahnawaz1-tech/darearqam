import { AlertCircle, CheckCircle2 } from 'lucide-react';

/** Success or error notice shown above forms (e.g. "reset link sent"). */
export function AuthStatus({
    children,
    tone = 'success',
}: {
    children?: React.ReactNode;
    tone?: 'success' | 'error';
}) {
    if (!children) return null;

    const error = tone === 'error';
    const Icon = error ? AlertCircle : CheckCircle2;

    return (
        <div
            role={error ? 'alert' : 'status'}
            className={`mb-5 flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-sm font-medium ${error ? 'border-danger-border bg-danger-soft text-danger-ink' : 'border-success-border bg-success-soft text-success-ink'}`}
        >
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{children}</span>
        </div>
    );
}
