import { Link, router } from '@inertiajs/react';
import { Download, Globe, LogOut, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { NavBrand } from '@/components/navigation/nav-brand';
import { NavPanel } from '@/components/navigation/nav-panel';
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet';
import { useNavigation } from '@/hooks/use-navigation';
import { LOCALES, useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';

/** The whole menu on a phone. It slides in from the side the language starts on. */
export function MobileNavigationDrawer({
    open,
    onClose,
}: {
    open: boolean;
    onClose: () => void;
}) {
    const { t, locale, setLocale, isRtl } = useI18n();
    const { url, groups, active } = useNavigation();
    const [languageOpen, setLanguageOpen] = useState(false);
    const closeRef = useRef<HTMLButtonElement>(null);

    // Back, forward and links outside the drawer change the page as well.
    useEffect(() => {
        onClose();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    const footerRow =
        'flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-start text-sm font-medium text-sidebar-foreground/85 outline-none hover:bg-sidebar-accent hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring';

    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
            <SheetContent
                side={isRtl ? 'right' : 'left'}
                aria-describedby={undefined}
                className="w-[86%] max-w-[340px] gap-0 border-sidebar-border bg-sidebar text-sidebar-foreground data-[state=closed]:duration-200 data-[state=open]:duration-300 motion-reduce:animate-none [&>button]:hidden"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    closeRef.current?.focus();
                }}
            >
                <SheetTitle className="sr-only">
                    {t('mobile.navigation')}
                </SheetTitle>
                <div className="flex items-center gap-3 px-3 pt-[calc(1rem+env(safe-area-inset-top))] pb-3">
                    <NavBrand />
                    <button
                        ref={closeRef}
                        type="button"
                        onClick={onClose}
                        aria-label={t('mobile.close')}
                        className="flex size-11 shrink-0 items-center justify-center rounded-full outline-none hover:bg-sidebar-accent focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                    >
                        <X className="size-5" aria-hidden />
                    </button>
                </div>

                <NavPanel
                    groups={groups}
                    active={active}
                    url={url}
                    touch
                    onOpen={onClose}
                />

                <div className="border-t border-sidebar-border px-3 pt-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))]">
                    <button
                        type="button"
                        className={footerRow}
                        onClick={() => {
                            onClose();
                            window.setTimeout(
                                () =>
                                    window.dispatchEvent(
                                        new Event('pwa:open-install-guide'),
                                    ),
                                250,
                            );
                        }}
                    >
                        <Download className="size-4 shrink-0" aria-hidden />
                        {t('pwa.mobileTitle')}
                    </button>
                    <button
                        type="button"
                        onClick={() => setLanguageOpen((value) => !value)}
                        aria-expanded={languageOpen}
                        className={footerRow}
                    >
                        <Globe className="size-4 shrink-0" aria-hidden />
                        {t('mobile.changeLanguage')}
                    </button>
                    {languageOpen && (
                        <div className="my-1 flex gap-2">
                            {LOCALES.map((item) => (
                                <button
                                    key={item.value}
                                    type="button"
                                    lang={item.value}
                                    aria-pressed={locale === item.value}
                                    onClick={() => setLocale(item.value)}
                                    className={cn(
                                        'min-h-11 flex-1 rounded-lg border border-sidebar-border px-2 text-sm font-semibold outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring',
                                        locale === item.value &&
                                            'bg-sidebar-primary text-sidebar-primary-foreground',
                                    )}
                                >
                                    {item.native}
                                </button>
                            ))}
                        </div>
                    )}
                    <Link
                        href={logout()}
                        as="button"
                        onClick={() => router.flushAll()}
                        className={footerRow}
                    >
                        <LogOut
                            className="size-4 shrink-0 rtl:rotate-180"
                            aria-hidden
                        />
                        {t('mobile.logout')}
                    </Link>
                </div>
            </SheetContent>
        </Sheet>
    );
}
