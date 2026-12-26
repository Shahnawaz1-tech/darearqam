import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { MobileAvatar } from '@/components/mobile/MobileAvatar';
import { StudentStatus } from '@/components/students/student-identity';
import { useI18n } from '@/lib/i18n';

type Props = {
    href: string;
    name: string;
    className?: string | null;
    roll?: string | null;
    photo?: string | null;
    status: string;
};

export function MobileStudentCard({ href, name, className, roll, photo, status }: Props) {
    const { t } = useI18n();

    return (
        <Link
            href={href}
            className="flex items-center gap-3 rounded-2xl bg-card p-3 shadow-sm active:bg-subtle"
        >
            <MobileAvatar name={name} src={photo} className="size-12" />
            <div className="min-w-0 flex-1 text-sm">
                <p className="truncate font-bold">{name}</p>
                {className && (
                    <p className="truncate text-xs text-foreground-tertiary">
                        {t('mobile.class')}: {className}
                    </p>
                )}
                {roll && (
                    <p className="truncate text-xs text-foreground-tertiary">
                        {t('mobile.rollNo')}: {roll}
                    </p>
                )}
            </div>
            <StudentStatus status={status} />
            <ChevronRight className="size-4 text-foreground-faint rtl:rotate-180" aria-hidden />
        </Link>
    );
}
