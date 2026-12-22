import { Link } from '@inertiajs/react';
import { useI18n } from '@/lib/i18n';
import { Ornament } from './ui';

export default function PageHeader({ title }: { title: string }) {
    const { t } = useI18n();

    return (
        <div className="pattern flex flex-col items-center bg-forest-deep px-4 py-12 text-center text-white">
            <h1 className="max-w-4xl text-2xl font-bold sm:text-4xl">
                {title}
            </h1>
            <Ornament className="my-3" />
            <Link
                href="/madrasa"
                className="text-sm text-white/75 hover:text-white"
            >
                {t('madrasa.backHome')}
            </Link>
        </div>
    );
}
