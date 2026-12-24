import { Head, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2, UserRound } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useStatusWords } from '@/lib/status-words';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

type StaffMember = {
    id: number;
    name: string;
    email: string;
    role: 'staff' | 'member';
    class_ids: number[];
    subject_ids: number[];
    is_protected: boolean;
    is_shared: boolean;
};

type ClassOption = {
    id: number;
    name: string;
    type: string;
    session: string;
};

type Props = {
    staff: StaffMember[];
    classes: ClassOption[];
    subjects: SubjectOption[];
};

type SubjectOption = {
    id: number;
    name: string;
    class_id: number;
};

export default function StaffPage({ staff, classes, subjects }: Props) {
    const [editing, setEditing] = useState<StaffMember | null>(null);
    const [creating, setCreating] = useState(false);
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [role, setRole] = useState<'staff' | 'member'>('staff');
    const [classIds, setClassIds] = useState<number[]>([]);
    const [subjectIds, setSubjectIds] = useState<number[]>([]);
    const { t } = useTranslation();
    const word = useStatusWords();
    const { errors } = usePage().props;

    const openCreate = () => {
        setEditing(null);
        setName('');
        setEmail('');
        setRole('staff');
        setClassIds([]);
        setSubjectIds([]);
        setCreating(true);
    };

    const openEdit = (member: StaffMember) => {
        setCreating(false);
        setEditing(member);
        setName(member.name);
        setEmail(member.email);
        setRole(member.role);
        setClassIds(member.class_ids);
        setSubjectIds(member.subject_ids ?? []);
    };

    const toggleClass = (classId: number) => {
        setClassIds((current) => current.includes(classId)
            ? current.filter((id) => id !== classId)
            : [...current, classId]);
    };

    const toggleSubject = (subjectId: number) => {
        setSubjectIds((current) => current.includes(subjectId)
            ? current.filter((id) => id !== subjectId)
            : [...current, subjectId]);
    };

    const closeForm = () => {
        setCreating(false);
        setEditing(null);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        if (editing) {
            router.patch(`/admin/staff/${editing.id}`, { name, email, role, class_ids: classIds, subject_ids: subjectIds }, { onSuccess: closeForm });
        } else {
            router.post('/admin/staff', { name, email, class_ids: classIds, subject_ids: subjectIds }, { onSuccess: closeForm });
        }
    };

    return (
        <>
            <Head title={t('mobile.teachers')} />
            <main className="p-4 sm:p-6">
                <div className="mx-auto max-w-[1400px]">
                    <div className="mb-5 flex items-center justify-between">
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.16em] text-iris-ink">{t('staff.peopleAccess')}</p>
                            <h1 className="text-2xl font-bold text-foreground">{t('mobile.teachers')}</h1>
                        </div>
                        <button type="button" onClick={openCreate} className="inline-flex items-center gap-2 rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">
                            <Plus className="size-4" /> {' '}{t('dash.addTeacher')}
                        </button>
                    </div>

                    <Dialog open={creating || editing !== null} onOpenChange={(open) => { if (!open) closeForm(); }}>
                        <DialogContent className="max-h-[calc(100svh-2rem)] gap-0 overflow-y-auto rounded-2xl border-border bg-card sm:max-w-3xl">
                            <DialogHeader className="mb-5">
                                <DialogTitle>{editing ? t('staff.editTeacher') : t('dash.addTeacher')}</DialogTitle>
                                <DialogDescription>{t('staff.manageAccountDetailsAndAssigned')}</DialogDescription>
                            </DialogHeader>
                            <form onSubmit={submit}>
                            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                <label className="text-xs font-medium text-foreground-tertiary">{t('finance.salaries.name')}
                                    <input required readOnly={editing?.is_shared} value={name} onChange={(event) => setName(event.target.value)} className="mt-1 h-10 w-full rounded-md border px-3 text-sm read-only:bg-muted read-only:text-muted-foreground" />
                                    {editing?.is_shared && <span className="mt-1 block font-normal">{t('users.sharedAccount')}</span>}
                                    {errors.name && <span className="mt-1 block font-normal text-destructive">{errors.name}</span>}
                                </label>
                                <label className="text-xs font-medium text-foreground-tertiary">{t('common.email')}
                                    <input required type="email" readOnly={editing !== null} value={email} onChange={(event) => setEmail(event.target.value)} className="mt-1 h-10 w-full rounded-md border px-3 text-sm read-only:bg-muted read-only:text-muted-foreground" />
                                    {editing !== null && <span className="mt-1 block font-normal">{t('users.emailOwnerOnly')}</span>}
                                    {errors.email && <span className="mt-1 block font-normal text-destructive">{errors.email}</span>}
                                </label>
                                {creating && <p className="text-xs text-foreground-tertiary md:col-span-2">{t('staff.theTeacherWillReceiveA')}</p>}
                                <label className="text-xs font-medium text-foreground-tertiary">{t('invitations.role')}
                                    <select value={role} onChange={(event) => setRole(event.target.value as 'staff' | 'member')} className="mt-1 h-10 w-full rounded-md border px-3 text-sm">
                                        <option value="staff">{t('staff.staffTeacher')}</option>
                                        <option value="member">{t('common.member')}</option>
                                    </select>
                                </label>
                            </div>
                            <fieldset className="mt-4">
                                <legend className="mb-2 text-xs font-semibold text-foreground-tertiary">{t('staff.assignedClasses')}</legend>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    {classes.map((item) => (
                                        <label key={item.id} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm text-foreground-secondary">
                                            <input type="checkbox" checked={classIds.includes(item.id)} onChange={() => toggleClass(item.id)} />
                                            {item.name}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <fieldset className="mt-4">
                                <legend className="mb-2 text-xs font-semibold text-foreground-tertiary">{t('staff.assignedSubjects')}</legend>
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    {subjects
                                        .filter((subject) => classIds.length === 0 || classIds.includes(subject.class_id))
                                        .map((subject) => (
                                            <label key={subject.id} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm text-foreground-secondary">
                                                <input type="checkbox" checked={subjectIds.includes(subject.id)} onChange={() => toggleSubject(subject.id)} />
                                                {subject.name}
                                            </label>
                                        ))}
                                </div>
                            </fieldset>
                            <div className="mt-5 flex justify-end gap-2">
                                <button type="button" onClick={closeForm} className="rounded-lg border px-4 py-2 text-sm font-semibold">{t('admission.form.copy.cancel')}</button>
                                <button type="submit" className="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">{t('staff.saveAssignments')}</button>
                            </div>
                            </form>
                        </DialogContent>
                    </Dialog>

                    <div className="overflow-x-auto rounded-xl border border-border bg-card">
                        <table className="table-stack w-full min-w-[760px] text-left text-sm">
                            <thead className="bg-muted text-xs uppercase text-muted-foreground">
                                <tr><th className="px-4 py-3">{t('role.staff')}</th><th className="px-4 py-3">{t('invitations.role')}</th><th className="px-4 py-3">{t('staff.assignedClasses')}</th><th className="px-4 py-3 text-right">{t('dash.actions')}</th></tr>
                            </thead>
                            <tbody>
                                {staff.map((member) => (
                                    <tr key={member.id} className="border-t">
                                        <td className="px-4 py-3"><div className="flex items-center gap-3"><span className="flex size-9 items-center justify-center rounded-full bg-iris-soft text-iris-ink"><UserRound className="size-4" /></span><div><p className="font-semibold">{member.name}</p><p className="text-xs text-muted-foreground">{member.email}</p></div></div></td>
                                        <td data-label={t('invitations.role')} className="px-4 py-3"><span className="rounded-full bg-subtle px-2 py-1 text-xs">{word(member.role)}</span></td>
                                        <td data-label={t('offline.classes')} className="px-4 py-3 text-xs text-foreground-tertiary">{member.class_ids.length ? classes.filter((item) => member.class_ids.includes(item.id)).map((item) => item.name).join(', ') : t('staff.noClassesAssigned')}</td>
                                        <td className="px-4 py-3"><div className="flex justify-end gap-2">{member.is_protected ? <span className="text-xs text-muted-foreground">{t('users.protectedAccount')}</span> : <><button type="button" title={t('staff.editTeacher')} onClick={() => openEdit(member)} className="rounded-md border p-2 text-foreground-tertiary hover:border-violet-500 hover:text-iris-ink"><Pencil className="size-4" /></button><button type="button" title={t('staff.removeTeacher')} onClick={() => confirm(t('staff.removeThisTeacherFromThe')) && router.delete(`/admin/staff/${member.id}`)} className="rounded-md border p-2 text-foreground-tertiary hover:border-rose-500 hover:text-danger-ink"><Trash2 className="size-4" /></button></>}</div></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </>
    );
}
