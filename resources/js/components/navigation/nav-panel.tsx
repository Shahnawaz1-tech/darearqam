import { Search, SearchX, X } from 'lucide-react';
import { useRef, type KeyboardEvent, type RefObject } from 'react';
import { NavTree, type ActiveNav } from '@/components/navigation/nav-tree';
import { useNavigationSearch } from '@/hooks/use-navigation';
import { useI18n } from '@/lib/i18n';
import type { NavGroup } from '@/lib/navigation';
import { cn } from '@/lib/utils';

/**
 * Search box and menu, shared by the open sidebar and the phone drawer.
 * Arrow keys walk through the rows, Enter in the box opens the first result
 * and Escape clears the words.
 */
export function NavPanel({
    groups,
    active,
    url,
    searchRef,
    touch = false,
    onOpen,
}: {
    groups: NavGroup[];
    active: ActiveNav;
    url: string;
    searchRef: RefObject<HTMLInputElement | null>;
    touch?: boolean;
    onOpen?: () => void;
}) {
    const { t, n } = useI18n();
    const { query, setQuery, searching, found } = useNavigationSearch(
        groups,
        url,
    );
    const list = useRef<HTMLElement>(null);
    const total = found.reduce((sum, group) => sum + group.items.length, 0);

    const rows = () =>
        Array.from(
            list.current?.querySelectorAll<HTMLElement>('[data-nav-row]') ?? [],
        );

    const onSearchKey = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Escape' && query) {
            event.preventDefault();
            setQuery('');
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            rows()[0]?.focus();
        }
        // While a word is still being composed, Enter only accepts it.
        if (
            event.key === 'Enter' &&
            searching &&
            !event.nativeEvent.isComposing
        ) {
            event.preventDefault();
            rows()[0]?.click();
        }
    };

    const onListKey = (event: KeyboardEvent<HTMLElement>) => {
        const all = rows();
        const at = all.indexOf(document.activeElement as HTMLElement);
        const next = {
            ArrowDown: at + 1,
            ArrowUp: at - 1,
            Home: 0,
            End: all.length - 1,
        }[event.key];
        if (at === -1 || next === undefined) return;

        event.preventDefault();
        if (next < 0) searchRef.current?.focus();
        else all[next]?.focus();
    };

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div role="search" className="relative mx-3 mt-1 mb-3 shrink-0">
                <Search
                    aria-hidden
                    className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-sidebar-foreground/70"
                />
                <input
                    ref={searchRef}
                    type="text"
                    inputMode="search"
                    enterKeyHint="search"
                    autoComplete="off"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={onSearchKey}
                    placeholder={t('nav.searchPlaceholder')}
                    aria-label={t('nav.searchPlaceholder')}
                    className={cn(
                        'w-full rounded-lg border border-sidebar-border bg-sidebar-accent ps-9 pe-10 text-sidebar-foreground outline-none placeholder:text-sidebar-foreground/70 focus-visible:border-sidebar-ring focus-visible:ring-2 focus-visible:ring-sidebar-ring/40',
                        // Text under 16px makes a phone zoom into the box.
                        touch ? 'h-11 text-base' : 'h-9 text-[13px]',
                    )}
                />
                {query && (
                    <button
                        type="button"
                        onClick={() => {
                            setQuery('');
                            searchRef.current?.focus();
                        }}
                        aria-label={t('nav.clearSearch')}
                        className="absolute end-1 top-1/2 flex size-8 -translate-y-1/2 items-center justify-center rounded-md text-sidebar-foreground/80 outline-none hover:text-sidebar-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                    >
                        <X className="size-4" aria-hidden />
                    </button>
                )}
            </div>

            <p role="status" className="sr-only">
                {searching &&
                    (total > 0
                        ? t('nav.pagesFound', { total: n(total) })
                        : t('nav.noMatches'))}
            </p>

            <nav
                ref={list}
                aria-label={t('mobile.navigation')}
                onKeyDown={onListKey}
                className={cn(
                    'min-h-0 flex-1 [scrollbar-width:thin] [scrollbar-color:var(--sidebar-border)_transparent] overflow-x-hidden overflow-y-auto overscroll-contain ps-3 pb-4',
                    // Room for the scrollbar is kept, so names do not wrap when it appears.
                    touch ? 'pe-3' : '[scrollbar-gutter:stable] pe-0.5',
                )}
            >
                {searching && total === 0 ? (
                    <div className="px-3 py-10 text-center text-sidebar-foreground">
                        <SearchX
                            className="mx-auto size-7 opacity-70"
                            aria-hidden
                        />
                        <p className="mt-3 text-sm font-semibold">
                            {t('nav.noMatches')}
                        </p>
                        <p className="mt-1 text-xs text-sidebar-foreground/80">
                            {t('nav.noMatchesHint')}
                        </p>
                    </div>
                ) : (
                    <NavTree
                        groups={found}
                        active={active}
                        url={url}
                        query={query}
                        searching={searching}
                        touch={touch}
                        onOpen={onOpen}
                    />
                )}
            </nav>
        </div>
    );
}
