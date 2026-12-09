import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

export function MobileAvatar({
    name,
    src,
    className,
}: {
    name: string;
    src?: string | null;
    className?: string;
}) {
    const getInitials = useInitials();

    return (
        <Avatar className={cn('size-11 shrink-0', className)}>
            <AvatarImage src={src ?? undefined} alt="" className="object-cover" />
            <AvatarFallback className="bg-gradient-to-br from-plum-200 to-butter-cream-300 font-bold text-plum">
                {getInitials(name)}
            </AvatarFallback>
        </Avatar>
    );
}
