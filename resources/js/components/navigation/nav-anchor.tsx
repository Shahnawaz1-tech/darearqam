import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import type { NavLink } from '@/lib/navigation';

/** A menu link. An address that sends a file is left to the browser. */
export function NavAnchor({
    item,
    active,
    ...props
}: { item: NavLink; active: boolean } & Omit<ComponentProps<'a'>, 'href'>) {
    if (item.file) return <a {...props} href={item.href} />;

    return (
        <Link
            {...(props as Omit<ComponentProps<typeof Link>, 'href'>)}
            href={item.href}
            aria-current={active ? 'page' : undefined}
        />
    );
}
