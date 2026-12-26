import { usePage } from '@inertiajs/react';
import { BookOpen, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { useBrand } from '@/hooks/use-brand';
import { cn } from '@/lib/utils';

/** The madrasa's logo, or a book when there is no picture to show. */
function BrandLogo({ className }: { className?: string }) {
    const { current } = usePage().props.tenancy;
    const src = current?.logo_url ?? '/madrasa-logo.png';
    const [broken, setBroken] = useState<string | null>(null);

    return (
        <span
            className={cn(
                'flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white p-1 ring-1 ring-sidebar-border',
                className,
            )}
        >
            {broken === src ? (
                <BookOpen aria-hidden className="size-6 text-plum" />
            ) : (
                <img
                    src={src}
                    alt=""
                    className="size-full object-contain"
                    onError={() => setBroken(src)}
                />
            )}
        </span>
    );
}

/** The mark of the platform itself, which is not one of the madrasas. */
function PlatformMark() {
    return (
        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-sidebar-primary text-sidebar-primary-foreground">
            <ShieldCheck aria-hidden className="size-6" />
        </span>
    );
}

/** Logo, madrasa name and the person's role in it. */
export function NavBrand({ compact = false }: { compact?: boolean }) {
    const { platform, name, role } = useBrand();
    const logo = platform ? <PlatformMark /> : <BrandLogo />;

    if (compact) {
        return (
            <>
                {logo}
                <span className="sr-only">{name}</span>
            </>
        );
    }

    return (
        <>
            {logo}
            <span className="min-w-0 flex-1">
                <span className="line-clamp-2 text-sm leading-tight font-bold text-sidebar-foreground">
                    {name}
                </span>
                <span className="mt-1 flex items-center gap-1.5 text-xs text-sidebar-foreground/80">
                    <span
                        aria-hidden
                        className="size-1.5 shrink-0 rounded-full bg-sidebar-primary"
                    />
                    <span className="truncate">{role}</span>
                </span>
            </span>
        </>
    );
}
