import { usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { translate, useI18n } from '@/lib/i18n';
import {
    buildNavigation,
    findActiveNavItem,
    homeHref,
    type NavGroup,
} from '@/lib/navigation';
import { searchNavigation } from '@/lib/navigation-search';
import { home as platformHome } from '@/routes/platform';

/** The signed-in person's menu and the one item the open page belongs to. */
export function useNavigation() {
    const { url, props } = usePage();
    const can = props.auth.can ?? {};
    const area = url.startsWith('/platform') ? '/platform' : '';
    const groups = useMemo(() => buildNavigation(can, area), [can, area]);
    const active = useMemo(() => findActiveNavItem(groups, url), [groups, url]);

    return {
        url,
        groups,
        active,
        home:
            groups.length === 0
                ? '/'
                : area && can['platform.manage']
                  ? platformHome.url()
                  : homeHref(can),
    };
}

/** Search in a menu. The words are dropped once a page has been opened. */
export function useNavigationSearch(groups: NavGroup[], url: string) {
    const { t } = useI18n();
    const [query, setQuery] = useState('');
    const [openedUrl, setOpenedUrl] = useState(url);

    if (openedUrl !== url) {
        setOpenedUrl(url);
        setQuery('');
    }

    // The English words are found as well, for someone typing on an English keyboard.
    const found = searchNavigation(groups, query, (label) => [
        t(label),
        translate('en', label),
    ]);

    return { query, setQuery, searching: query.trim() !== '', found };
}
