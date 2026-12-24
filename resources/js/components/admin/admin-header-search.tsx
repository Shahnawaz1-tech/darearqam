import { useCallback, useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    CalendarCheck,
    Command,
    CornerDownLeft,
    GraduationCap,
    LayoutDashboard,
    Loader2,
    Search,
    Sparkles,
    UserPlus,
    UserRound,
    Users,
    Wallet,
    Bell,
    X,
} from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { Badge } from '@/components/ui/badge';
import { useI18n } from '@/lib/i18n';

interface SearchResultItem {
    id: string;
    title: string;
    subtitle: string;
    category: 'students' | 'staff' | 'classes' | 'fees' | 'notices' | 'actions';
    url: string;
    badge: string;
    icon: string;
}

interface SearchResponse {
    query: string;
    total: number;
    results: {
        actions: SearchResultItem[];
        students: SearchResultItem[];
        staff: SearchResultItem[];
        classes: SearchResultItem[];
        fees: SearchResultItem[];
        notices: SearchResultItem[];
    };
}

const CATEGORY_TABS = [
    { key: 'all', labelKey: 'mobile.all' },
    { key: 'students', labelKey: 'offline.students' },
    { key: 'staff', labelKey: 'mobile.teachers' },
    { key: 'classes', labelKey: 'offline.classes' },
    { key: 'fees', labelKey: 'nav.fees' },
    { key: 'notices', labelKey: 'nav.notices' },
    { key: 'actions', labelKey: 'dash.actions' },
] as const;

export function AdminHeaderSearch() {
    const { t } = useI18n();
    const [isOpen, setIsOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [activeTab, setActiveTab] = useState<string>('all');
    const [isLoading, setIsLoading] = useState(false);
    const [results, setResults] = useState<SearchResponse['results']>({
        actions: [],
        students: [],
        staff: [],
        classes: [],
        fees: [],
        notices: [],
    });
    const [selectedIndex, setSelectedIndex] = useState(0);
    const debounceRef = useRef<NodeJS.Timeout | null>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    // Flatten visible items based on current category tab for keyboard navigation
    const getFlattenedResults = useCallback((): SearchResultItem[] => {
        if (activeTab === 'all') {
            return [
                ...results.actions,
                ...results.students,
                ...results.staff,
                ...results.classes,
                ...results.fees,
                ...results.notices,
            ];
        }
        return (results[activeTab as keyof typeof results] || []) as SearchResultItem[];
    }, [activeTab, results]);

    const flattened = getFlattenedResults();

    // Fetch search results from backend API
    const performSearch = useCallback(async (searchQuery: string, category: string) => {
        setIsLoading(true);
        try {
            const params = new URLSearchParams({
                q: searchQuery,
                category: category,
            });
            const res = await fetch(`/admin/search?${params.toString()}`, {
                headers: {
                    Accept: 'application/json',
                },
            });
            if (res.ok) {
                const data: SearchResponse = await res.json();
                setResults(data.results);
                setSelectedIndex(0);
            }
        } catch (err) {
            console.error('Failed to search workspace', err);
        } finally {
            setIsLoading(false);
        }
    }, []);

    // Debounce search query
    useEffect(() => {
        if (!isOpen) return;

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            performSearch(query, activeTab);
        }, 200);

        return () => {
            if (debounceRef.current) {
                clearTimeout(debounceRef.current);
            }
        };
    }, [query, activeTab, isOpen, performSearch]);

    // Keyboard shortcut to open modal (Ctrl+K or Cmd+K)
    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setIsOpen((prev) => !prev);
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    // Focus input on dialog open
    useEffect(() => {
        if (isOpen) {
            setTimeout(() => {
                inputRef.current?.focus();
            }, 80);
        } else {
            setQuery('');
            setActiveTab('all');
        }
    }, [isOpen]);

    // Navigate to selected result
    const handleSelect = (item: SearchResultItem) => {
        setIsOpen(false);
        router.visit(item.url);
    };

    // Keyboard navigation within results
    const handleInputKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setSelectedIndex((prev) => (flattened.length ? (prev + 1) % flattened.length : 0));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setSelectedIndex((prev) => (flattened.length ? (prev - 1 + flattened.length) % flattened.length : 0));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (flattened[selectedIndex]) {
                handleSelect(flattened[selectedIndex]);
            }
        } else if (e.key === 'Escape') {
            setIsOpen(false);
        }
    };

    // Render category icon
    const renderIcon = (iconName: string, category: string) => {
        const iconClasses = 'size-4 shrink-0';
        switch (category) {
            case 'students':
                return <GraduationCap className={`${iconClasses} text-emerald-500`} />;
            case 'staff':
                return <UserRound className={`${iconClasses} text-sky-500`} />;
            case 'classes':
                return <BookOpen className={`${iconClasses} text-indigo-500`} />;
            case 'fees':
                return <Wallet className={`${iconClasses} text-amber-500`} />;
            case 'notices':
                return <Bell className={`${iconClasses} text-rose-500`} />;
            case 'actions':
            default:
                if (iconName === 'UserPlus') return <UserPlus className={`${iconClasses} text-violet-500`} />;
                if (iconName === 'CalendarCheck') return <CalendarCheck className={`${iconClasses} text-teal-500`} />;
                if (iconName === 'Users') return <Users className={`${iconClasses} text-blue-500`} />;
                return <Sparkles className={`${iconClasses} text-violet-500`} />;
        }
    };

    return (
        <>
            {/* Header Search Trigger Button matching image UI */}
            <button
                type="button"
                onClick={() => setIsOpen(true)}
                className="group relative flex size-10 shrink-0 items-center justify-center gap-2.5 rounded-xl border border-border/80 bg-page px-3.5 text-xs text-foreground-tertiary shadow-2xs transition-all duration-200 hover:border-border-strong hover:bg-card hover:text-foreground focus:outline-none focus-visible:ring-2 focus-visible:ring-iris/30 lg:w-72 lg:justify-start xl:w-80"
                aria-label={`${t('nav.searchAll')} (Ctrl+K)`}
            >
                <Search className="size-4 shrink-0 text-foreground-faint transition-transform duration-200 group-hover:scale-110 group-hover:text-foreground-tertiary" />
                <span className="hidden truncate text-xs font-normal text-foreground-faint group-hover:text-foreground-tertiary lg:block">
                    {t('nav.searchAll')}
                </span>
                <kbd className="ms-auto hidden items-center gap-0.5 rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold text-foreground-faint shadow-2xs lg:flex">
                    <Command className="size-2.5" /> K
                </kbd>
            </button>

            {/* Global Search Dialog Modal */}
            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                <DialogContent className="max-w-2xl gap-0 overflow-hidden rounded-2xl border border-border bg-card/95 p-0 shadow-2xl backdrop-blur-xl sm:max-w-2xl">
                    <DialogTitle className="sr-only">{t('adminHeaderSearch.globalSearch')}</DialogTitle>

                    {/* Search Input Bar */}
                    <div className="relative flex items-center border-b border-border/80 px-4 py-3">
                        <Search className="mr-3 size-5 shrink-0 text-iris-ink" />
                        <input
                            ref={inputRef}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={handleInputKeyDown}
                            placeholder={t('adminHeaderSearch.typeToSearchStudentsStaff')}
                            className="h-10 w-full bg-transparent text-sm text-foreground placeholder-foreground-faint focus:outline-none"
                        />
                        {query && (
                            <button
                                type="button"
                                onClick={() => setQuery('')}
                                className="mr-2 rounded-full p-1 text-foreground-faint hover:bg-subtle hover:text-foreground-tertiary"
                            >
                                <X className="size-4" />
                            </button>
                        )}
                        {isLoading && (
                            <Loader2 className="size-4.5 shrink-0 animate-spin text-iris-ink" />
                        )}
                    </div>

                    {/* Category Filter Pills */}
                    <div className="flex items-center gap-1.5 overflow-x-auto border-b border-border-subtle bg-muted/70 px-4 py-2 no-scrollbar">
                        {CATEGORY_TABS.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveTab(tab.key)}
                                className={`rounded-full px-2.5 py-1 text-xs font-medium transition-colors ${
                                    activeTab === tab.key
                                        ? 'bg-violet-600 text-white shadow-xs'
                                        : 'text-foreground-tertiary hover:bg-subtle-strong/70 hover:text-foreground'
                                }`}
                            >
                                {t(tab.labelKey)}
                            </button>
                        ))}
                    </div>

                    {/* Search Results List */}
                    <div className="max-h-[360px] overflow-y-auto p-2">
                        {flattened.length === 0 ? (
                            <div className="flex flex-col items-center justify-center py-10 text-center">
                                <div className="flex size-12 items-center justify-center rounded-2xl bg-iris-soft/70 text-iris-ink">
                                    <Search className="size-6" />
                                </div>
                                <h3 className="mt-3 text-sm font-semibold text-foreground">
                                    {query ? t('adminHeaderSearch.noResultsFoundForQuery', { query }) : t('adminHeaderSearch.quickNavigation')}
                                </h3>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {query
                                        ? t('adminHeaderSearch.trySearchingWithAStudent')
                                        : t('adminHeaderSearch.startTypingOrSelectA')}
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-1">
                                {flattened.map((item, idx) => {
                                    const isSelected = idx === selectedIndex;
                                    return (
                                        <div
                                            key={item.id}
                                            onClick={() => handleSelect(item)}
                                            onMouseEnter={() => setSelectedIndex(idx)}
                                            className={`group flex cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2.5 transition-all ${
                                                isSelected
                                                    ? 'bg-iris-soft text-iris-ink shadow-xs ring-1 ring-iris-border/80'
                                                    : 'hover:bg-subtle/70'
                                            }`}
                                        >
                                            <div className="flex min-w-0 items-center gap-3">
                                                <div
                                                    className={`flex size-8 shrink-0 items-center justify-center rounded-lg border ${
                                                        isSelected
                                                            ? 'border-iris-border bg-card'
                                                            : 'border-border/80 bg-muted'
                                                    }`}
                                                >
                                                    {renderIcon(item.icon, item.category)}
                                                </div>
                                                <div className="min-w-0">
                                                    <div className="flex items-center gap-2">
                                                        <span className="truncate text-sm font-medium text-foreground">
                                                            {item.title}
                                                        </span>
                                                        <Badge
                                                            variant="outline"
                                                            className="text-[10px] font-medium uppercase tracking-wider text-muted-foreground"
                                                        >
                                                            {item.badge}
                                                        </Badge>
                                                    </div>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {item.subtitle}
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="flex shrink-0 items-center gap-2">
                                                <span
                                                    className={`hidden text-xs font-medium text-iris-ink transition-opacity md:inline-block ${
                                                        isSelected ? 'opacity-100' : 'opacity-0'
                                                    }`}
                                                >
                                                    {t('adminHeaderSearch.jumpTo')}
                                                </span>
                                                <ArrowRight
                                                    className={`size-4 text-foreground-faint transition-transform ${
                                                        isSelected
                                                            ? 'translate-x-0.5 text-iris-ink'
                                                            : 'text-foreground-faint'
                                                    }`}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* Footer Shortcut Hints */}
                    <div className="flex items-center justify-between border-t border-border/80 bg-muted/80 px-4 py-2.5 text-[11px] text-muted-foreground">
                        <div className="flex items-center gap-3">
                            <span className="flex items-center gap-1">
                                <kbd className="rounded border border-border bg-card px-1 py-0.5 font-mono text-[10px] shadow-xs">
                                    ↑
                                </kbd>
                                <kbd className="rounded border border-border bg-card px-1 py-0.5 font-mono text-[10px] shadow-xs">
                                    ↓
                                </kbd>
                                {t('adminHeaderSearch.navigate')}
                            </span>
                            <span className="flex items-center gap-1">
                                <kbd className="flex items-center gap-0.5 rounded border border-border bg-card px-1 py-0.5 font-mono text-[10px] shadow-xs">
                                    <CornerDownLeft className="size-2.5" />
                                    Enter
                                </kbd>
                                {t('admission.form.select')}
                            </span>
                        </div>
                        <span className="flex items-center gap-1">
                            <kbd className="rounded border border-border bg-card px-1.5 py-0.5 font-mono text-[10px] shadow-xs">
                                ESC
                            </kbd>
                            {t('mobile.close')}
                        </span>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
