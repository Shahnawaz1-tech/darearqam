import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { adminNavigation } from '@/lib/admin-navigation';
import {
    buildNavigation,
    findActiveNavItem,
    homeHref,
    type NavGroup,
} from '@/lib/navigation';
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
        () => {
            const groups = withWaiting(buildNavigation(can, area), waiting);
            return can['admin.dashboard'] && !area ? adminNavigation(groups, can) : groups;
        },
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
