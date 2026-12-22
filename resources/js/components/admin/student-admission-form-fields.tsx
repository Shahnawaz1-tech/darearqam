import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import {
    PersonalDetails, GuardianDetails, EmergencyContact, AddressDetails,
    AcademicDetails, AdmissionDetails, DocumentsUpload, admissionLabels, documentLabel,
} from '@/components/admin/admission-steps';
import { admissionCopy, admissionText, formatDigits, maskPhone } from '@/components/admin/admission-form-data';
import type {
    AdmissionLang, StudentFormData, StudentSelectField, FormErrors,
    ClassOption, AcademicSessionOption, SectionOption, BranchOption, TeacherOption,
} from '@/components/admin/admission-form-data';

export function StudentFormFields({
    data,
    errors,
    classes,
    academicSessions,
    currentAcademicSessionId,
    canOverrideCapacity,
    branches,
    sections,
    teachers,
    onChange,
    photoFile,
    onPhotoSelect,
    admissionNumber,
    className = 'grid min-w-0 gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 [&>div]:min-w-0',
    lang = 'en',
    step,
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    currentAcademicSessionId: number | null;
    canOverrideCapacity: boolean;
    branches: BranchOption[];
    sections: SectionOption[];
    teachers: TeacherOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
    photoFile?: File | null;
    onPhotoSelect?: (file: File | null) => void;
    admissionNumber?: string | null;
    className?: string;
    lang?: AdmissionLang;
    step?: number;
}) {
    const selectedClass = classes.find((item) => String(item.id) === data.class_id);
    const selectedSection = sections.find((section) => String(section.id) === data.section_id);
    const eligibleSections = sections.filter(
        (section) =>
            String(section.class_id) === data.class_id &&
            (!section.branch_id || String(section.branch_id) === data.branch_id),
    );
    const copy = admissionCopy[lang];
    const changeField = (key: keyof StudentFormData, value: string) => {
        onChange(key, value);
        if (key === 'class_id') {
            const selected = classes.find((item) => String(item.id) === value);
            const eligibleSections = sections.filter((section) => String(section.class_id) === value && (!section.branch_id || String(section.branch_id) === data.branch_id));
            const sessionId = selected?.academic_session_ids.includes(currentAcademicSessionId ?? -1)
                ? String(currentAcademicSessionId)
                : selected?.academic_session_id ? String(selected.academic_session_id) : '';
            onChange('academic_session_id', sessionId);
            onChange('session', selected?.session ?? '');
            onChange('section_id', eligibleSections.length === 1 ? String(eligibleSections[0].id) : '');
        }
        if (key === 'branch_id') {
            const eligibleSections = sections.filter((section) => String(section.class_id) === data.class_id && (!section.branch_id || String(section.branch_id) === value));
            onChange('section_id', eligibleSections.length === 1 ? String(eligibleSections[0].id) : '');
        }
    };
    function field(
        key: StudentSelectField,
    ): React.SelectHTMLAttributes<HTMLSelectElement> & { value: string };
    function field(
        key: keyof StudentFormData,
    ): React.InputHTMLAttributes<HTMLInputElement> & { value: string };
    function field(key: keyof StudentFormData):
        | (React.SelectHTMLAttributes<HTMLSelectElement> & { value: string })
        | (React.InputHTMLAttributes<HTMLInputElement> & { value: string }) {
        return {
            name: key,
            value: data[key],
            onChange: (
                e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
            ) => {
            if (['phone', 'guardian_phone', 'guardian_whatsapp', 'emergency_contact'].includes(key)) {
                changeField(key, maskPhone(e.target.value));
                return;
            }
            if (key === 'b_form' || key === 'guardian_cnic') {
                changeField(key, formatDigits(e.target.value, [5, 7, 1]));
                return;
            }
            changeField(key, e.target.value);
            },
            ...(['phone', 'guardian_phone', 'guardian_whatsapp', 'emergency_contact'].includes(key)
                ? { inputMode: 'tel' as const, maxLength: 16, pattern: '(?:\\+92|0)3\\d{2}-?\\d{7}' }
                : {}),
            ...(key === 'b_form' || key === 'guardian_cnic'
                ? { inputMode: 'numeric' as const, maxLength: 15, pattern: '\\d{5}-\\d{7}-\\d' }
                : {}),
            ...(key === 'guardian_email' || key === 'email'
                ? { maxLength: 150 }
                : {}),
        };
    }
    const [photoPreview, setPhotoPreview] = useState<string | null>(null);
    useEffect(() => {
        if (!photoFile) {
            setPhotoPreview(null);
            return;
        }
        const preview = URL.createObjectURL(photoFile);
        setPhotoPreview(preview);
        return () => URL.revokeObjectURL(preview);
    }, [photoFile]);

    const studyPrograms = ['programNazra', 'programHifz', 'programTajweed', 'programDars', 'other'];
    const isOtherProgram = ['en', 'ur', 'ar'].some((locale) => data.study_program === admissionText(locale as AdmissionLang, 'other'));
    const age = (() => {
        if (!data.date_of_birth) return '';
        const birthDate = new Date(`${data.date_of_birth}T00:00:00`);
        if (Number.isNaN(birthDate.getTime())) return '';
        const today = new Date();
        let years = today.getFullYear() - birthDate.getFullYear();
        const monthDifference = today.getMonth() - birthDate.getMonth();
        if (monthDifference < 0 || (monthDifference === 0 && today.getDate() < birthDate.getDate())) years--;
        return years >= 0 ? String(years) : '';
    })();

    return (
        <div className="space-y-5">
            <PersonalDetails step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section1}</h3>
                    <p className="text-sm text-muted-foreground">{admissionText(lang, 'personalHelp')}</p>
                </div>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.studentName} *</label><Input required maxLength={100} placeholder={copy.studentName} {...field('name')} /><InputError message={errors.name} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.fatherName} *</label><Input required maxLength={100} {...field('father_name')} /><InputError message={errors.father_name} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.dob} *</label><Input required type="date" max={new Date().toISOString().slice(0, 10)} {...field('date_of_birth')} /><InputError message={errors.date_of_birth} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.age}</label><Input readOnly value={age} /></div>
                    <div>
                        <span className="mb-1.5 block text-sm font-medium">{copy.gender} *</span>
                        <div className="flex gap-4 pt-2">
                            <label className="flex items-center gap-2 text-sm"><input required type="radio" name="gender" value="male" className="accent-brand" checked={data.gender === 'male'} onChange={() => changeField('gender', 'male')} />{copy.male}</label>
                            <label className="flex items-center gap-2 text-sm"><input type="radio" name="gender" value="female" className="accent-brand" checked={data.gender === 'female'} onChange={() => changeField('gender', 'female')} />{copy.female}</label>
                        </div>
                        <InputError message={errors.gender} className="mt-1" />
                    </div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.bform}</label><Input {...field('b_form')} /><InputError message={errors.b_form} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.mark}</label><Input maxLength={255} {...field('distinguishing_mark')} /><InputError message={errors.distinguishing_mark} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.mobile} *</label><Input required type="tel" {...field('phone')} /><InputError message={errors.phone} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.admissionDate} *</label><Input required type="date" {...field('admission_date')} /><InputError message={errors.admission_date} className="mt-1" /></div>
                </div>
            </section>
            </PersonalDetails>
            <GuardianDetails step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section3}</h3>
                    <p className="text-sm text-muted-foreground">{admissionText(lang, 'guardianHelp')}</p>
                </div>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'mother')}</label><Input maxLength={100} {...field('mother_name')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'guardian')}</label><Input maxLength={100} {...field('guardian_name')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'relationship')}</label><Input maxLength={50} {...field('guardian_relationship')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'guardianPhone')}</label><Input type="tel" {...field('guardian_phone')} /><InputError message={errors.guardian_phone} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'whatsapp')}</label><Input type="tel" {...field('guardian_whatsapp')} /><InputError message={errors.guardian_whatsapp} className="mt-1" /></div>
                    <label className="flex items-start gap-2 text-sm sm:col-span-2">
                        <input type="checkbox" name="can_receive_attendance_alerts" value="1" checked={data.can_receive_attendance_alerts === '1'} onChange={(event) => changeField('can_receive_attendance_alerts', event.target.checked ? '1' : '0')} className="mt-0.5 accent-brand" />
                        <span>{admissionText(lang, 'alerts')}</span>
                    </label>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'email')}</label><Input type="email" {...field('guardian_email')} /><InputError message={errors.guardian_email} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'cnic')}</label><Input {...field('guardian_cnic')} /><InputError message={errors.guardian_cnic} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'occupation')}</label><Input maxLength={120} {...field('guardian_occupation')} /></div>
                </div>
            </section>
            </GuardianDetails>
            <EmergencyContact step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <h3 className="font-semibold text-foreground">{admissionLabels(lang)[2]}</h3>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'stepEmergency')} *</label><Input required type="tel" {...field('emergency_contact')} /><InputError message={errors.emergency_contact} className="mt-1" /></div>
                </div>
            </section>
            </EmergencyContact>
            <AddressDetails step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <h3 className="font-semibold text-foreground">{admissionLabels(lang)[3]}</h3>
                <div className={className}>
                    <div className="sm:col-span-2 lg:col-span-3"><label className="mb-1.5 block text-sm font-medium">{copy.address} *</label><textarea name="address" required maxLength={1000} className="min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] focus-visible:outline-none" value={data.address} onChange={(event) => changeField('address', event.target.value)} /><InputError message={errors.address} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.city}</label><Input maxLength={80} {...field('city')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.district}</label><Input maxLength={80} {...field('district')} /></div>
                </div>
            </section>
            </AddressDetails>
            <AcademicDetails step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section2}</h3>
                    <p className="text-sm text-muted-foreground">{admissionText(lang, 'academicHelp')}</p>
                </div>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.requestedClass}</label><select className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('requested_class')}><option value="">{admissionText(lang, 'select')}</option>{classes.map((item) => <option key={item.id} value={item.name} disabled={!item.is_active}>{item.name}{item.is_active ? '' : ` (${admissionText(lang, 'inactive')})`}</option>)}</select><InputError message={errors.requested_class} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'class')} *</label><select name="class_id" required className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm" value={data.class_id} onChange={(event) => changeField('class_id', event.target.value)}><option value="">{admissionText(lang, 'selectClass')}</option>{classes.map((item) => <option key={item.id} value={item.id} disabled={!item.is_active}>{item.name}</option>)}</select><InputError message={errors.class_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'branch')}</label><select className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm" {...field('branch_id')}><option value="">{admissionText(lang, 'mainBranch')}</option>{branches.map((branch) => <option key={branch.id} value={branch.id}>{branch.name}</option>)}</select><InputError message={errors.branch_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'section')}{eligibleSections.length > 0 ? ' *' : ''}</label><select required={eligibleSections.length > 0} className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('section_id')}><option value="">{admissionText(lang, 'selectSection')}</option>{eligibleSections.map((section) => <option key={section.id} value={section.id}>{section.name}{section.capacity === null ? '' : ` · ${section.active_students_count}/${section.capacity}`}</option>)}</select><InputError message={errors.section_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'session')} *</label><select required {...field('academic_session_id')} className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm"><option value="">{admissionText(lang, 'selectSession')}</option>{academicSessions.filter((session) => !selectedClass || selectedClass.academic_session_ids.length === 0 || selectedClass.academic_session_ids.includes(session.id)).map((session) => <option key={session.id} value={session.id}>{session.name}{session.is_current ? ` (${admissionText(lang, 'current')})` : ''}</option>)}</select><InputError message={errors.academic_session_id} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'teacher')}</label><select className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm" disabled={!data.class_id} {...field('assigned_teacher_id')}><option value="">{admissionText(lang, 'noTeacher')}</option>{teachers.filter((teacher) => teacher.class_ids.includes(Number(data.class_id))).map((teacher) => <option key={teacher.id} value={teacher.id}>{teacher.name}</option>)}</select><InputError message={errors.assigned_teacher_id} className="mt-1" /></div>
                    {selectedClass && <p className="text-sm text-muted-foreground sm:col-span-2 lg:col-span-3">{admissionText(lang, 'capacity')}: {selectedClass.capacity === null ? admissionText(lang, 'unlimited') : `${selectedClass.active_students_count} / ${selectedClass.capacity} ${admissionText(lang, 'activeStudents')}`}{selectedSection && selectedSection.capacity !== null ? ` · ${admissionText(lang, 'sectionCapacity')}: ${selectedSection.capacity}` : ''}</p>}
                    {canOverrideCapacity && <label className="flex items-start gap-2 text-sm sm:col-span-2 lg:col-span-3"><input type="checkbox" name="capacity_override" value="1" checked={data.capacity_override === '1'} onChange={(event) => changeField('capacity_override', event.target.checked ? '1' : '0')} className="mt-0.5 accent-brand" /><span><span className="block font-medium">{admissionText(lang, 'override')}</span><span className="text-xs text-muted-foreground">{admissionText(lang, 'overrideHelp')}</span><InputError message={errors.capacity_override} className="mt-1" /></span></label>}
                </div>
            </section>
            </AcademicDetails>
            <AdmissionDetails step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <h3 className="font-semibold text-foreground">{admissionLabels(lang)[5]}</h3>
                <div className={className}>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.department}</label><select name="study_program" className="h-11 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm" value={data.study_program} onChange={(event) => changeField('study_program', event.target.value)}><option value="">{admissionText(lang, 'selectProgram')}</option>{studyPrograms.map((program) => <option key={program} value={admissionText('en', program)}>{admissionText(lang, program)}</option>)}{data.study_program && !studyPrograms.some((program) => admissionText('en', program) === data.study_program) && <option value={data.study_program}>{data.study_program}</option>}</select></div>
                    {isOtherProgram && <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'otherDepartment')}</label><Input maxLength={100} {...field('department')} /></div>}
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.previousSchool}</label><Input maxLength={150} {...field('previous_school')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.previousClass}</label><Input maxLength={100} {...field('previous_class')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.qualification}</label><Input maxLength={150} {...field('academic_qualification')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'monthlyFee')}</label><Input type="number" min="0" step="0.01" {...field('monthly_fee')} /><InputError message={errors.monthly_fee} className="mt-1" /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{copy.admissionNumber}</label><Input readOnly value={admissionNumber || admissionText(lang, 'generated')} /></div>
                </div>
            </section>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <div>
                    <h3 className="font-semibold text-foreground">{copy.section6}</h3>
                    <p className="text-sm text-muted-foreground" dir="auto">{admissionText(lang, 'declarationHelp')}</p>
                </div>
                <label className="flex items-start gap-2 text-sm"><input type="checkbox" name="parent_declaration_accepted" value="1" required className="mt-1 accent-brand" checked={data.parent_declaration_accepted === '1'} onChange={(event) => changeField('parent_declaration_accepted', event.target.checked ? '1' : '0')} />{admissionText(lang, 'agree')} *</label>
                <InputError message={errors.parent_declaration_accepted} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'signature')}</label><Input maxLength={100} {...field('parent_signature_name')} /></div>
                    <div><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'declarationDate')}</label><Input type="date" {...field('declaration_date')} /></div>
                </div>
            </section>
            </AdmissionDetails>
            <DocumentsUpload step={step}>
            <section className="space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5">
                <h3 className="font-semibold text-foreground">{admissionLabels(lang)[6]}</h3>
                <div className={className}>
                    {onPhotoSelect && <div className="sm:col-span-2 lg:col-span-3"><label className="mb-1.5 block text-sm font-medium">{admissionText(lang, 'studentPhoto')}</label><Input id="student-photo" name="photo" type="file" className="min-w-0 w-full h-11 text-xs sm:text-sm" accept="image/jpeg,image/png,image/webp" onChange={(event) => {
                        const file = event.currentTarget.files?.[0] ?? null;
                        event.currentTarget.setCustomValidity(file && file.size > 2 * 1024 * 1024
                            ? admissionText(lang, 'photoSize')
                            : '');
                        onPhotoSelect(file && file.size > 2 * 1024 * 1024 ? null : file);
                        if (!event.currentTarget.validity.valid) event.currentTarget.reportValidity();
                    }} /><p className="mt-1 text-xs text-muted-foreground">{admissionText(lang, 'photoHelp')}</p>{photoFile && <div className="mt-2 flex flex-wrap items-center gap-2 text-sm"><span dir="auto">{photoFile.name}</span><button type="button" className="text-primary underline" onClick={() => onPhotoSelect(null)}>{admissionText(lang, 'remove')}</button></div>}{photoPreview && <img src={photoPreview} alt={admissionText(lang, 'selectedPhoto')} className="mt-2 size-20 rounded-md border border-border object-cover" />}</div>}
                    <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={data.has_two_photos === '1'} onChange={(event) => changeField('has_two_photos', event.target.checked ? '1' : '0')} className="mt-1 accent-brand" />{documentLabel('has_two_photos', lang)}</label>
                    <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={data.has_b_form_copy === '1'} onChange={(event) => changeField('has_b_form_copy', event.target.checked ? '1' : '0')} className="mt-1 accent-brand" />{documentLabel('has_b_form_copy', lang)}</label>
                    <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={data.has_father_cnic_copy === '1'} onChange={(event) => changeField('has_father_cnic_copy', event.target.checked ? '1' : '0')} className="mt-1 accent-brand" />{documentLabel('has_father_cnic_copy', lang)}</label>
                    <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={data.has_previous_certificate === '1'} onChange={(event) => changeField('has_previous_certificate', event.target.checked ? '1' : '0')} className="mt-1 accent-brand" />{documentLabel('has_previous_certificate', lang)}</label>
                </div>
            </section>
            </DocumentsUpload>
        </div>
    );
}

// ─── Page ─────────────────────────────────────────────────────────────────────

