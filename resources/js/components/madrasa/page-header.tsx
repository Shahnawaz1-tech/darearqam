import { ChevronRight } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { Ornament, SmartLink } from './ui';

export default function PageHeader({
    title,
    parent,
}: {
    title: string;
    /** The list this page belongs to. */
    parent?: { label: string; href: string };
}) {
    const { t } = useI18n();
    const steps = [{ label: t('madrasa.home'), href: '/madrasa' }];
    if (parent) steps.push(parent);

    return (
        <div className="pattern flex flex-col items-center bg-forest-deep px-4 py-12 text-center text-white">
            <h1 className="max-w-4xl text-2xl font-bold sm:text-4xl">
                {title}
            </h1>
            <Ornament className="my-3" />
            <nav aria-label={t('madrasa.path')}>
                <ol className="flex flex-wrap items-center justify-center gap-x-1.5 text-sm text-white/75">
                    {steps.map((step) => (
                        <li
                            key={step.href}
                            className="flex items-center gap-1.5"
                        >
                            <SmartLink
                                href={step.href}
                                className="py-1 underline-offset-4 hover:text-white hover:underline"
                            >
                                {step.label}
                            </SmartLink>
                            <ChevronRight
                                aria-hidden="true"
                                className="size-3.5 rtl:rotate-180"
                            />
                        </li>
                    ))}
                    <li aria-current="page" className="max-w-60 truncate">
                        {title}
                    </li>
                </ol>
            </nav>
        </div>
    );
}
