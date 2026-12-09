import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

type Props = {
    icon: LucideIcon;
    value: string | number;
    label: string;
    tone?: 'plum' | 'green';
    className?: string;
};

export function MobileStatCard({ icon: Icon, value, label, tone = 'plum', className }: Props) {
    return (
        <div
            className={cn(
                'flex flex-col items-center gap-1 rounded-2xl p-4 text-center shadow-sm',
                tone === 'plum'
                    ? 'bg-plum-100 text-plum'
                    : 'bg-spring-green-100 text-spring-green-600',
                className,
            )}
        >
            <Icon className="size-7" aria-hidden />
            <span className="text-2xl leading-tight font-bold text-foreground">{value}</span>
            <span className="text-xs font-medium text-foreground-secondary">{label}</span>
        </div>
    );
}
