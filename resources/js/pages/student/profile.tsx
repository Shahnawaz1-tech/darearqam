import { Form, Head, Link, usePage, usePoll } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useStudentShell } from '@/layouts/student-layout';
import { dashboard } from '@/routes/student';
import type { Auth } from '@/types';
import { useI18n } from '@/lib/i18n';

type StudentIdCard = {
    schoolName: string;
    studentName: string;
    admissionNumber: string | null;
    rollNumber: string | null;
    className: string | null;
    sectionName: string | null;
    sessionName: string | null;
    photoUrl: string | null;
    downloadUrl: string;
    qrSvg: string;
};

export default function StudentProfile() {
    const { auth, idCard } = usePage<{ auth: Auth; idCard: StudentIdCard }>().props;
    const { lang, t } = useStudentShell();
    const { t: translate } = useI18n();
    const DirectionIcon = lang !== 'en' ? ArrowRight : ArrowLeft;
    const initials = auth.user.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0] ?? '').join('').toUpperCase();
    usePoll(15000, { only: ['idCard'] }, { background: 'pause' });

    return (
        <>
            <Head title={t.profileSettings} />
            <main className="min-h-[calc(100vh-4rem)] bg-[var(--page)] p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex max-w-3xl flex-col gap-5">
                    <Link href={dashboard()} className="inline-flex w-fit items-center gap-2 text-sm font-medium text-[var(--brand)] hover:underline">
                        <DirectionIcon className="size-4" aria-hidden="true" />
                        {t.backToDashboard}
                    </Link>

                    <section className="rounded-xl border border-[var(--student-border)] bg-white p-5 shadow-[var(--student-shadow)] sm:p-7">
                        <div className="mb-4">
                            <h2 className="text-lg font-bold text-slate-800">{t.studentIdCard}</h2>
                            <p className="mt-1 text-sm text-slate-500">{idCard.schoolName}</p>
                        </div>
                        <div dir="ltr" className="mx-auto grid w-full max-w-[520px] grid-cols-[1fr_96px] overflow-hidden rounded-2xl border border-emerald-900/15 bg-white shadow-lg">
                            <div className="col-span-2 bg-emerald-900 px-5 py-4 text-white">
                                <p className="text-xs font-bold uppercase tracking-widest">{idCard.schoolName}</p>
                                <p className="mt-1 text-[10px] font-medium uppercase tracking-[0.2em] text-emerald-100">{t.studentIdCard}</p>
                            </div>
                            <div className="space-y-3 p-5">
                                <div><p className="text-[10px] font-semibold uppercase tracking-wide text-slate-500">{t.fullName}</p><p className="truncate text-base font-bold text-slate-900">{idCard.studentName}</p></div>
                                <div className="grid grid-cols-2 gap-3">
                                    <CardField label={t.rollNumber} value={idCard.rollNumber || '—'} />
                                    <CardField label={t.admissionNumber} value={idCard.admissionNumber || '—'} />
                                    <CardField label={t.classesNav} value={idCard.className || '—'} />
                                    <CardField label={t.sectionName} value={idCard.sectionName || '—'} />
                                    <CardField label={t.academicSession} value={idCard.sessionName || '—'} />
                                </div>
                            </div>
                            <div className="flex items-center justify-center bg-emerald-50 p-3">
                                <div className="flex aspect-[3/4] w-full items-center justify-center overflow-hidden rounded-lg border border-emerald-900/10 bg-white text-xl font-bold text-emerald-900">
                                    {idCard.photoUrl ? <img src={idCard.photoUrl} alt={idCard.studentName} className="h-full w-full object-cover" /> : initials}
                                </div>
                            </div>
                            <div className="col-span-2 flex flex-col items-center gap-2 border-t bg-white p-4">
                                <div className="size-36 [&_svg]:size-full" aria-label={translate('profile.studentAttendanceQrCode')} dangerouslySetInnerHTML={{ __html: idCard.qrSvg }} />
                                <p className="text-center text-xs text-slate-500">{translate('profile.scanThisQrAtSchool')}</p>
                            </div>
                        </div>
                        <div className="mt-5 flex justify-center">
                            <Button asChild><a href={idCard.downloadUrl}>{t.downloadIdCard}</a></Button>
                        </div>
                    </section>

                    <p className="rounded-xl border border-[var(--student-border)] bg-white p-4 text-sm text-slate-600">{t.selfCheckInOff}</p>

                    <section className="rounded-xl border border-[var(--student-border)] bg-white p-5 shadow-[var(--student-shadow)] sm:p-7">
                        <div className="mb-6 flex items-center gap-4">
                            <Avatar className="size-16 border-4 border-[var(--brand-soft)]">
                                <AvatarImage src={auth.user.avatar ?? undefined} alt={auth.user.name} className="object-cover" />
                                <AvatarFallback className="bg-[var(--brand-soft)] text-lg font-bold text-[var(--brand)]">{initials}</AvatarFallback>
                            </Avatar>
                            <div>
                                <Heading variant="small" title={t.personalInformation} description={t.profileDescription} />
                            </div>
                        </div>

                        <Form
                            {...ProfileController.updateFromStudent.form()}
                            options={{ preserveScroll: true }}
                            className="space-y-5"
                        >
                            {({ processing, errors, recentlySuccessful }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="student-profile-name">{t.fullName}</Label>
                                        <Input
                                            id="student-profile-name"
                                            name="name"
                                            defaultValue={auth.user.name}
                                            autoComplete="name"
                                            required
                                            maxLength={255}
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="student-profile-email">{t.emailAddress}</Label>
                                        <Input
                                            id="student-profile-email"
                                            name="email"
                                            type="email"
                                            defaultValue={auth.user.email}
                                            autoComplete="email"
                                            required
                                            maxLength={255}
                                        />
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="student-profile-phone">{t.phoneNumber}</Label>
                                        <Input
                                            id="student-profile-phone"
                                            name="phone"
                                            type="tel"
                                            defaultValue={auth.user.phone ?? ''}
                                            autoComplete="tel"
                                            maxLength={32}
                                        />
                                        <InputError message={errors.phone} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="student-profile-avatar">{t.profilePhoto}</Label>
                                        <Input
                                            id="student-profile-avatar"
                                            name="avatar"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                        />
                                        {auth.user.avatar && (
                                            <label className="flex w-fit items-center gap-2 text-xs text-slate-600">
                                                <input type="checkbox" name="remove_avatar" value="1" className="size-4 accent-[var(--brand)]" />
                                                {t.removePhoto}
                                            </label>
                                        )}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3">
                                        <Button type="submit" disabled={processing}>
                                            {processing ? '…' : t.saveChanges}
                                        </Button>
                                        {recentlySuccessful && (
                                            <p role="status" aria-live="polite" className="text-sm text-[var(--ok)]">
                                                {t.saved}
                                            </p>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>
                </div>
            </main>
        </>
    );
}

function CardField({ label, value }: { label: string; value: string }) {
    return <div className="min-w-0"><p className="text-[9px] font-semibold uppercase tracking-wide text-slate-500">{label}</p><p className="truncate text-xs font-semibold text-slate-800">{value}</p></div>;
}
