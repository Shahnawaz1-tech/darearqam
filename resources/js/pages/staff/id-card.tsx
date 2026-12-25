import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Props = {
    idCard: { schoolName: string; name: string; role: string; qrSvg: string };
};

/** The card of the teacher or staff member who is signed in, and nobody else's. */
export default function StaffIdCard({ idCard }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('idCards.staffIdCard')} />
            <main className="mx-auto grid max-w-xl gap-5 p-4 sm:p-8 print:block print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <div>
                        <h1 className="text-2xl font-bold">
                            {t('idCards.staffIdCard')}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {t('idCard.useThisQrCodeFor')}
                        </p>
                    </div>
                    <Button className="min-h-10" onClick={() => window.print()}>
                        <Printer aria-hidden />
                        {t('exams.print')}
                    </Button>
                </div>
                <article className="grid grid-cols-[1fr_140px] gap-4 overflow-hidden rounded-2xl border-2 border-emerald-900 bg-white p-5 text-slate-900 shadow-lg [print-color-adjust:exact] print:rounded-none print:border-0 print:p-3 print:shadow-none">
                    <div className="col-span-2 -mx-5 -mt-5 bg-emerald-900 p-4 text-white print:-mx-3 print:-mt-3 print:p-2">
                        <p className="text-xs font-bold tracking-widest uppercase rtl:tracking-normal">
                            {idCard.schoolName}
                        </p>
                        <p className="mt-1 text-[10px] tracking-wider uppercase rtl:tracking-normal">
                            {t('idCards.staffIdCard')}
                        </p>
                    </div>
                    <div className="min-w-0 self-center">
                        <p className="text-xs text-slate-600">
                            {t('academics.name')}
                        </p>
                        <p className="text-xl font-bold break-words">
                            <bdi>{idCard.name}</bdi>
                        </p>
                        <p className="mt-3 text-sm text-slate-600 print:mt-1">
                            {t(`role.${idCard.role}` as TranslationKey)}
                        </p>
                    </div>
                    <div
                        className="size-32 [&_svg]:size-full"
                        dangerouslySetInnerHTML={{ __html: idCard.qrSvg }}
                    />
                </article>
            </main>
            <style>
                {'@media print { @page { size: 86mm 54mm; margin: 0; } }'}
            </style>
        </>
    );
}
