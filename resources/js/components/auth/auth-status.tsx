import { CheckCircle2 } from 'lucide-react';

/** Success notice shown above auth forms (e.g. "reset link sent"). */
export function AuthStatus({ children }: { children?: React.ReactNode }) {
    if (!children) return null;

    return (
        <div role="status" className="mb-5 flex items-start gap-2.5 rounded-xl border border-success-border bg-success-soft px-3.5 py-3 text-sm font-medium text-success-ink">
            <CheckCircle2 className="mt-0.5 size-4 shrink-0" aria-hidden />
            <span>{children}</span>
        </div>
    );
}
