import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export default function StaffIdCard({ idCard }: { idCard: { schoolName: string; name: string; role: string; qrSvg: string } }) {
    const { t } = useI18n();
    return <><Head title={t('idCards.staffIdCard')} /><main className="mx-auto grid max-w-xl gap-5 p-4 sm:p-8"><div className="flex items-center justify-between print:hidden"><div><h1 className="text-2xl font-bold">{t('idCards.staffIdCard')}</h1><p className="text-sm text-muted-foreground">{t('idCard.useThisQrCodeFor')}</p></div><Button onClick={() => window.print()}><Printer className="mr-2 size-4" />{t('exams.print')}</Button></div><article className="grid grid-cols-[1fr_140px] gap-4 rounded-2xl border-2 border-emerald-900 bg-white p-5 shadow-lg print:shadow-none"><div className="col-span-2 -mx-5 -mt-5 bg-emerald-900 p-4 text-white"><p className="text-xs font-bold uppercase tracking-widest">{idCard.schoolName}</p><p className="mt-1 text-[10px] uppercase tracking-wider">Teacher & Staff ID</p></div><div className="self-center"><p className="text-xs uppercase text-slate-500">Name</p><p className="break-words text-xl font-bold">{idCard.name}</p><p className="mt-3 text-sm text-slate-600">{idCard.role}</p></div><div className="size-32 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: idCard.qrSvg }} /></article></main><style>{'@media print { @page { size: 86mm 54mm; margin: 0; } }'}</style></>;
}
