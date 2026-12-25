import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Palette, ShieldCheck, UserRound } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { edit as editAppearance } from '@/routes/appearance';
import type { User } from '@/types';
import { useI18n } from '@/lib/i18n';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const { t } = useI18n();
    const cleanup = useMobileNavigation();
    const { tenancy } = usePage<{ tenancy: { current?: { role: string } } }>()
        .props;
    const isStudent = tenancy.current?.role === 'student';
    const profileUrl = isStudent ? '/student/profile' : edit();

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                    <UserInfo user={user} showEmail showPhone />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={profileUrl}
                        prefetch
                        onClick={cleanup}
                    >
                        <UserRound className="me-2" />
                        {t('userMenuContent.myProfile')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={editSecurity()}
                        prefetch
                        onClick={cleanup}
                    >
                        <ShieldCheck className="me-2" />
                        {t('userMenuContent.security')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={editAppearance()}
                        prefetch
                        onClick={cleanup}
                    >
                        <Palette className="me-2" />
                        {t('userMenuContent.appearance')}
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer text-danger-ink focus:text-danger-ink"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut className="me-2" />
                    {t('userMenuContent.logOut')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
