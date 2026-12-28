import { Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { AdminHeaderNotifications } from '@/components/admin/admin-header-notifications';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useBrand } from '@/hooks/use-brand';
import { useInitials } from '@/hooks/use-initials';
import { useI18n } from '@/lib/i18n';
import { edit as profileEdit } from '@/routes/profile';

/** Plum app header used on the mobile dashboard (menu, brand, bell, avatar). */
export function MobileHeader({ onMenu }: { onMenu: () => void }) {
    const page = usePage();
    const { t } = useI18n();
    const { name } = useBrand();
    const getInitials = useInitials();
    const user = page.props.auth.user;
    const can = page.props.auth.can ?? {};
    const tenant = page.props.tenancy.current;
    const profileHref =
        tenant?.role === 'student' ? '/student/profile' : profileEdit.url();

    return (
        <header className="sticky top-0 z-30 flex h-[calc(3.5rem+env(safe-area-inset-top))] items-center gap-3 bg-plum px-3 pt-[env(safe-area-inset-top)] text-white shadow-md print:hidden">
            <button
                type="button"
                onClick={onMenu}
                aria-label={t('mobile.openMenu')}
                className="flex size-11 items-center justify-center rounded-xl hover:bg-white/10"
            >
                <Menu className="size-6" aria-hidden />
            </button>
            <div className="min-w-0 flex-1 text-sm leading-tight font-bold">
                <span className="line-clamp-2">{name}</span>
            </div>
            {(can['notifications.view'] || can['notifications.own']) && (
                <AdminHeaderNotifications />
            )}
            {user && (
                <Link
                    href={profileHref}
                    aria-label={user.name}
                    className="shrink-0 rounded-full ring-2 ring-white/40"
                >
                    <Avatar className="size-9">
                        <AvatarImage src={user.avatar ?? undefined} alt="" />
                        <AvatarFallback className="bg-butter-cream text-xs font-black text-plum">
                            {getInitials(user.name)}
                        </AvatarFallback>
                    </Avatar>
                </Link>
            )}
        </header>
    );
}
