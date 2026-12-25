import { Link } from '@inertiajs/react';
import { MoreHorizontal, type LucideIcon } from 'lucide-react';
import { Fragment } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n } from '@/lib/i18n';

export type MenuItem = {
    label: string;
    icon: LucideIcon;
    /** Leads to a page … */
    href?: string;
    /** … or does something, usually after a question. */
    onSelect?: () => void;
    destructive?: boolean;
};

/** Everything that can be done with one record, behind one button. */
export function RowMenu({
    name,
    items,
}: {
    name: string;
    items: (MenuItem | false | null | undefined)[];
}) {
    const { t } = useI18n();
    const shown = items.filter((item) => item != null && item !== false);
    if (shown.length === 0) return null;

    return (
        // A question may open from here, so the menu does not hold the page.
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    aria-label={t('academics.actionsFor', {
                        name: isolate(name),
                    })}
                >
                    <MoreHorizontal aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-48">
                {shown.map((item, index) => (
                    <Fragment key={item.label}>
                        {item.destructive &&
                            index > 0 &&
                            !shown[index - 1].destructive && (
                                <DropdownMenuSeparator />
                            )}
                        <DropdownMenuItem
                            asChild={item.href !== undefined}
                            variant={
                                item.destructive ? 'destructive' : 'default'
                            }
                            onSelect={item.onSelect}
                        >
                            {item.href === undefined ? (
                                <>
                                    <item.icon aria-hidden="true" />
                                    {item.label}
                                </>
                            ) : (
                                <Link href={item.href}>
                                    <item.icon aria-hidden="true" />
                                    {item.label}
                                </Link>
                            )}
                        </DropdownMenuItem>
                    </Fragment>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
