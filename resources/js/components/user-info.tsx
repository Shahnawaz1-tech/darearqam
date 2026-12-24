import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { User } from '@/types';

export function UserInfo({
    user,
    showEmail = false,
    showPhone = false,
    collapsed = false,
    inSidebar = false,
}: {
    user: User;
    showEmail?: boolean;
    showPhone?: boolean;
    collapsed?: boolean;
    inSidebar?: boolean;
}) {
    const getInitials = useInitials();

    return (
        <>
            <Avatar className="size-9 shrink-0 overflow-hidden rounded-full ring-2 ring-background">
                <AvatarImage src={user.avatar ?? undefined} alt={user.name} />
                <AvatarFallback
                    className={cn(
                        'rounded-full font-semibold',
                        inSidebar
                            ? 'bg-spring-green-400 text-plum-900'
                            : 'bg-iris-soft text-iris-ink',
                    )}
                >
                    {getInitials(user.name)}
                </AvatarFallback>
            </Avatar>
            <div
                className={cn(
                    'grid min-w-0 flex-1 text-start text-sm leading-tight',
                    collapsed && 'group-data-[collapsible=icon]:hidden',
                )}
            >
                <span className="truncate font-semibold">{user.name}</span>
                {showEmail && (
                    <span
                        className={cn(
                            'truncate text-xs',
                            inSidebar
                                ? 'text-sidebar-foreground/80'
                                : 'text-muted-foreground',
                        )}
                    >
                        {user.email}
                    </span>
                )}
                {showPhone && user.phone && (
                    <span
                        className={cn(
                            'truncate text-xs',
                            inSidebar
                                ? 'text-sidebar-foreground/80'
                                : 'text-muted-foreground',
                        )}
                    >
                        {user.phone}
                    </span>
                )}
            </div>
        </>
    );
}
