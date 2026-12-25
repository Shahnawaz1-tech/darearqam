import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import type { NavLink } from '@/lib/navigation';

/** A menu link. */
export function NavAnchor({
    item,
    active,
    ...props
}: { item: NavLink; active: boolean } & Omit<ComponentProps<'a'>, 'href'>) {
    return (
        <Link
            {...(props as Omit<ComponentProps<typeof Link>, 'href'>)}
            href={item.href}
            aria-current={active ? 'page' : undefined}
        />
    );
}
