import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';

/** The student's photo; their initials while there is none, or when it cannot be loaded. */
export function StudentAvatar({
    name,
    photo,
    className,
}: {
    name: string;
    photo: string | null;
    className?: string;
}) {
    const initials = useInitials();

    return (
        <Avatar
            className={cn(
                'size-11 border border-border bg-card shadow-xs',
                className,
            )}
        >
            {/* The name is written beside it, so the photo needs no words. */}
            <AvatarImage
                src={photo ?? undefined}
                alt=""
                className="object-cover"
            />
            <AvatarFallback className="bg-iris-soft text-sm font-semibold text-iris-ink">
                {initials(name)}
            </AvatarFallback>
        </Avatar>
    );
}

const tones: Record<string, string> = {
    active: 'bg-success-soft text-success-ink',
    pending_admission: 'bg-warning-soft text-warning-ink',
    suspended: 'bg-warning-soft text-warning-ink',
    transferred: 'bg-iris-soft text-iris-ink',
    graduated: 'bg-info-soft text-info-ink',
    dropped: 'bg-danger-soft text-danger-ink',
    withdrawn: 'bg-danger-soft text-danger-ink',
};

export function StudentStatus({ status }: { status: string }) {
    const word = useStatusWords();

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
                tones[status] ?? 'bg-subtle text-foreground-tertiary',
            )}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current"
            />
            {word(status)}
        </span>
    );
}
