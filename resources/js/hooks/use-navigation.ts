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

/** The menu says how many wait, so nobody has to open the page to find out. */
const withWaiting = (groups: NavGroup[], waiting: number): NavGroup[] =>
    waiting === 0
        ? groups
        : groups.map((group) => ({
              ...group,
              items: group.items.map((item) =>
                  item.key === 'user-approvals' ? { ...item, waiting } : item,
              ),
          }));

/** The signed-in person's menu and the one item the open page belongs to. */
export function useNavigation() {
    const { url, props } = usePage();
    const can = props.auth.can ?? {};
    const area = url.startsWith('/platform') ? '/platform' : '';
    const waiting = props.waitingRegistrations ?? 0;
    const groups = useMemo(
        () => withWaiting(buildNavigation(can, area), waiting),
        [can, area, waiting],
    );
    const active = useMemo(() => findActiveNavItem(groups, url), [groups, url]);

    return {
        url,
        groups,
        active,
        home:
            groups.length === 0
                ? '/'
                : area && can['platform.view']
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
