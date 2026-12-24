import { Link } from '@inertiajs/react';
import { ChevronLeft, Menu } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    useMobileLayout,
    usePageHeaderRegistration,
} from '@/layouts/mobile/MobileAppLayout';
import { useI18n } from '@/lib/i18n';

type Props = {
    title: string;
    /** `menu` opens the drawer; a string is a back link; `history` goes back. */
    leading?: 'menu' | 'history' | string;
    action?: ReactNode;
};

/** Plum sub-page header: leading button, centred title, trailing action. */
export function MobilePageHeader({ title, leading = 'menu', action }: Props) {
    usePageHeaderRegistration();
    const { openDrawer } = useMobileLayout();
    const { t } = useI18n();
    const cls =
        'flex size-11 items-center justify-center rounded-xl hover:bg-white/10';

    return (
        <header className="sticky top-0 z-30 flex h-[calc(3.5rem+env(safe-area-inset-top))] items-center gap-2 bg-plum px-3 pt-[env(safe-area-inset-top)] text-white shadow-md print:hidden">
            {leading === 'menu' ? (
                <button
                    type="button"
                    onClick={openDrawer}
                    aria-label={t('mobile.openMenu')}
                    className={cls}
                >
                    <Menu className="size-6" aria-hidden />
                </button>
            ) : leading === 'history' ? (
                <button
                    type="button"
                    onClick={() => window.history.back()}
                    aria-label={t('mobile.back')}
                    className={cls}
                >
                    <ChevronLeft
                        className="size-6 rtl:rotate-180"
                        aria-hidden
                    />
                </button>
            ) : (
                <Link
                    href={leading}
                    aria-label={t('mobile.back')}
                    className={cls}
                >
                    <ChevronLeft
                        className="size-6 rtl:rotate-180"
                        aria-hidden
                    />
                </Link>
            )}
            <h1 className="min-w-0 flex-1 truncate text-center text-lg font-semibold">
                {title}
            </h1>
            <div className="flex min-w-10 items-center justify-end">
                {action}
            </div>
        </header>
    );
}
