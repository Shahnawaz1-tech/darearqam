import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { QrScanner } from '@/components/attendance/qr-scanner';

export default function AttendanceScan({ scanUrl }: { scanUrl: string }) {
    return <><Head title="Scan attendance ID" /><main className="mx-auto grid max-w-2xl gap-5 p-4 sm:p-8"><Link href="/staff/dashboard" className="flex w-fit items-center gap-2 text-sm text-muted-foreground"><ArrowLeft className="size-4" />Dashboard</Link><header><h1 className="text-2xl font-bold">QR attendance scanner</h1><p className="mt-1 text-sm text-muted-foreground">Scan a student in a class assigned to you, or scan your own staff ID. Admins can scan any active school ID.</p></header><QrScanner endpoint={scanUrl} /></main></>;
}
