import {
    CalendarDays,
    GraduationCap,
    IdCard,
    MapPin,
    UserRound,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useSeatLabel } from '@/components/academics/place-fields';
import { SectionOptions } from '@/components/admin/section-options';
import { Field } from '@/components/classwork/shared';
import { Input } from '@/components/ui/input';
import {
    admissionCopy,
    admissionText,
    formatDigits,
    maskPhone,
} from '@/components/admin/admission-form-data';
import type {
    AdmissionLang,
    AcademicSessionOption,
    BranchOption,
    ClassOption,
    FormErrors,
    SectionOption,
    StudentFormData,
    StudentSelectField,
} from '@/components/admin/admission-form-data';
import { nextSection, seatsLeft, sectionsOf } from '@/lib/section-seats';

/** Boxes to type in and lists to choose from look the same. */
const control =
    'h-11 w-full rounded-lg border border-input bg-card px-3 text-sm text-foreground shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-card';

function Section({
    icon: Icon,
    title,
    help,
    children,
}: {
    icon: LucideIcon;
    title: string;
    help: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-xl border border-border bg-card shadow-xs">
            <div className="flex items-center gap-3 border-b border-border px-4 py-3 sm:px-5">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                    <Icon className="size-5" aria-hidden="true" />
                </span>
                <div className="min-w-0">
                    <h3 className="font-semibold text-foreground">{title}</h3>
                    <p className="text-sm text-muted-foreground">{help}</p>
                </div>
            </div>
            <div className="p-4 sm:p-5">{children}</div>
        </section>
    );
}

export function StudentFormFields({
    data,
    errors,
    classes,
    academicSessions,
    currentAcademicSessionId,
    branches,
    sections,
    onChange,
    admissionNumber,
    nextNumber,
    hasLogin = false,
    className = 'grid min-w-0 gap-4 grid-cols-1 sm:grid-cols-2 [&>div]:min-w-0',
    lang = 'en',
    ownClass,
    ownSection,
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    currentAcademicSessionId: number | null;
    branches: BranchOption[];
    sections: SectionOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
    /** The number this student already has. */
    admissionNumber?: string | null;
    /** What a new student of the chosen session gets on saving. */
    nextNumber?: string;
    hasLogin?: boolean;
    className?: string;
    lang?: AdmissionLang;
    /** Where this student already sits, so that a full place stays open to them. */
    ownClass?: string;
    ownSection?: string;
}) {
    const seatLabel = useSeatLabel();
    const selectedClass = classes.find(
        (item) => String(item.id) === data.class_id,
    );
    const eligibleSections = sectionsOf(
        sections,
        data.class_id,
        data.branch_id,
    );
    const selectedSection = eligibleSections.find(
        (section) => String(section.id) === data.section_id,
    );
    const allFull =
        eligibleSections.length > 0 &&
        eligibleSections.every(
            (section) =>
                seatsLeft(section) === 0 && String(section.id) !== ownSection,
        );
    const copy = admissionCopy[lang];

    const changeField = (key: keyof StudentFormData, value: string) => {
        onChange(key, value);
        if (key === 'class_id') {
            const selected = classes.find((item) => String(item.id) === value);
            const sessionId = selected?.academic_session_ids.includes(
                currentAcademicSessionId ?? -1,
            )
                ? String(currentAcademicSessionId)
                : selected?.academic_session_id
                  ? String(selected.academic_session_id)
                  : '';
            onChange('academic_session_id', sessionId);
            onChange('session', selected?.session ?? '');
            onChange(
                'section_id',
                nextSection(sections, value, data.branch_id),
            );
        }
        if (key === 'branch_id') {
            onChange('section_id', nextSection(sections, data.class_id, value));
        }
    };

    function field(
        key: StudentSelectField,
    ): React.SelectHTMLAttributes<HTMLSelectElement> & { value: string };
    function field(
        key: keyof StudentFormData,
    ): React.InputHTMLAttributes<HTMLInputElement> & { value: string };
    function field(key: keyof StudentFormData):
        | (React.SelectHTMLAttributes<HTMLSelectElement> & {
              value: string;
          })
        | (React.InputHTMLAttributes<HTMLInputElement> & {
              value: string;
          }) {
        return {
            name: key,
            value: data[key],
            onChange: (
                event: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
            ) => {
                if (['phone', 'guardian_phone'].includes(key)) {
                    changeField(key, maskPhone(event.target.value));
                    return;
                }
                if (key === 'b_form' || key === 'guardian_cnic') {
                    changeField(
                        key,
                        formatDigits(event.target.value, [5, 7, 1]),
                    );
                    return;
                }
                changeField(key, event.target.value);
            },
            ...(['phone', 'guardian_phone'].includes(key)
                ? {
                      inputMode: 'tel' as const,
                      maxLength: 16,
                      pattern: '(?:\\+92|0)3\\d{2}-?\\d{7}',
                  }
                : {}),
        };
    }

    return (
        <div className="space-y-5">
            <section className="grid overflow-hidden rounded-xl border border-brand/30 bg-card shadow-xs sm:grid-cols-2">
                <div className="flex items-center gap-4 border-b border-brand/20 bg-brand/10 p-4 sm:border-e sm:border-b-0 sm:p-5">
                    <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand text-white">
                        <IdCard className="size-6" aria-hidden="true" />
                    </span>
                    <div className="min-w-0">
                        <p className="text-sm font-medium text-foreground">
                            {copy.admissionNumber}
                        </p>
                        {/* Read out again when another session changes it. */}
                        <output className="block text-2xl leading-tight font-bold break-words text-brand-ink tabular-nums">
                            {admissionNumber || nextNumber ? (
                                <bdi dir="ltr">
                                    {admissionNumber || nextNumber}
                                </bdi>
                            ) : (
                                <span className="text-base">
                                    {admissionText(
                                        lang,
                                        'generatedAutomatically',
                                    )}
                                </span>
                            )}
                        </output>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {admissionText(
                                lang,
                                admissionNumber
                                    ? 'numberGiven'
                                    : nextNumber
                                      ? 'numberOnSaving'
                                      : 'numberNeedsSession',
                            )}
                        </p>
                    </div>
                </div>
                <div className="flex items-center gap-4 p-4 sm:p-5">
                    <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                        <CalendarDays className="size-6" aria-hidden="true" />
                    </span>
                    <Field
                        label={copy.admissionDate}
                        needed
                        error={errors.admission_date}
                        className="min-w-0 flex-1"
                    >
                        <Input
                            required
                            type="date"
                            className={control}
                            {...field('admission_date')}
                        />
                    </Field>
                </div>
            </section>

            <section className="rounded-xl border border-border bg-card p-4 shadow-xs sm:p-5">
                <div className="flex items-start gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                        <GraduationCap className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0 space-y-1">
                        <h3 className="font-semibold text-foreground">{lang === 'ur' ? 'رول نمبر' : lang === 'ar' ? 'رقم الجلوس' : 'Roll number'}</h3>
                        <output className="block font-semibold text-brand-ink">
                            {data.roll_number ? <bdi dir="ltr">{data.roll_number}</bdi> : lang === 'ur' ? 'محفوظ کرنے پر خودکار' : lang === 'ar' ? 'يُنشأ تلقائياً عند الحفظ' : 'Assigned automatically on save'}
                        </output>
                        <p className="text-sm text-muted-foreground">
                            {lang === 'ur' ? 'کلاس کے پہلے انگریزی حرف سے، مثلاً Q-001۔' : lang === 'ar' ? 'يبدأ بالحرف الأول من اسم الصف بالإنجليزية، مثل Q-001.' : 'Uses the first English letter of the class, for example Q-001.'}
                        </p>
                    </div>
                </div>
                {selectedClass && (
                    <div aria-live="polite" className="mt-4 flex flex-wrap items-center gap-2 border-t border-border pt-3 text-sm">
                        <span className="inline-flex min-w-0 items-center gap-2 rounded-lg bg-brand/10 px-3 py-1.5 text-brand-ink">
                            <GraduationCap className="size-4 shrink-0" aria-hidden="true" />
                            <span className="break-words">{selectedClass.name}</span>
                        </span>
                        {selectedSection && (
                            <span className="rounded-lg border border-border px-3 py-1.5 text-muted-foreground break-words">
                                {selectedSection.name}
                            </span>
                        )}
                    </div>
                )}
            </section>

            <Section
                icon={UserRound}
                title={copy.section1}
                help={admissionText(lang, 'personalHelp')}
            >
                <div className={className}>
                    <Field label={copy.studentName} needed error={errors.name}>
                        <Input
                            required
                            maxLength={100}
                            className={control}
                            {...field('name')}
                        />
                    </Field>
                    <Field
                        label={copy.fatherName}
                        needed
                        error={errors.father_name}
                    >
                        <Input
                            required
                            maxLength={100}
                            className={control}
                            {...field('father_name')}
                        />
                    </Field>
                    <Field label={copy.dob} needed error={errors.date_of_birth}>
                        <Input
                            required
                            type="date"
                            max={new Date().toISOString().slice(0, 10)}
                            className={control}
                            {...field('date_of_birth')}
                        />
                    </Field>
                    <Field label={copy.gender} needed error={errors.gender}>
                        <select
                            required
                            className={control}
                            {...field('gender')}
                        >
                            <option value="">
                                {admissionText(lang, 'select')}
                            </option>
                            <option value="male">{copy.male}</option>
                            <option value="female">{copy.female}</option>
                            <option value="other">
                                {admissionText(lang, 'other')}
                            </option>
                        </select>
                    </Field>
                    <Field
                        label={admissionText(lang, 'studentPhone')}
                        error={errors.phone}
                    >
                        <Input
                            type="tel"
                            dir="ltr"
                            className={`${control} rtl:text-right`}
                            {...field('phone')}
                        />
                    </Field>
                    <Field
                        label={admissionText(lang, 'studentEmail')}
                        hint={admissionText(
                            lang,
                            hasLogin ? 'studentEmailLogin' : 'studentEmailHelp',
                        )}
                        error={errors.email}
                    >
                        <Input
                            type="email"
                            dir="ltr"
                            maxLength={150}
                            readOnly={hasLogin}
                            className={`${control} rtl:text-right`}
                            {...field('email')}
                        />
                    </Field>
                </div>
            </Section>

            <Section
                icon={UsersRound}
                title={copy.section3}
                help={admissionText(lang, 'guardianHelp')}
            >
                <div className={className}>
                    <Field
                        label={admissionText(lang, 'relationship')}
                        error={errors.guardian_relationship}
                    >
                        <select
                            className={control}
                            {...field('guardian_relationship')}
                        >
                            <option value="Father">
                                {admissionText(lang, 'father')}
                            </option>
                            <option value="Guardian">
                                {admissionText(lang, 'guardianRole')}
                            </option>
                        </select>
                    </Field>
                    <Field
                        label={admissionText(lang, 'guardianPhone')}
                        error={errors.guardian_phone}
                    >
                        <Input
                            type="tel"
                            dir="ltr"
                            className={`${control} rtl:text-right`}
                            {...field('guardian_phone')}
                        />
                    </Field>
                </div>
            </Section>

            <Section
                icon={GraduationCap}
                title={admissionText(lang, 'admissionInformation')}
                help={admissionText(lang, 'academicHelp')}
            >
                <div className={className}>
                    <Field
                        label={admissionText(lang, 'session')}
                        needed
                        error={errors.academic_session_id}
                    >
                        <select
                            required
                            className={control}
                            {...field('academic_session_id')}
                        >
                            <option value="">
                                {admissionText(lang, 'selectSession')}
                            </option>
                            {academicSessions
                                .filter(
                                    (session) =>
                                        !selectedClass ||
                                        selectedClass.academic_session_ids
                                            .length === 0 ||
                                        selectedClass.academic_session_ids.includes(
                                            session.id,
                                        ),
                                )
                                .map((session) => (
                                    <option key={session.id} value={session.id}>
                                        {session.name}
                                        {session.is_current
                                            ? ` (${admissionText(lang, 'current')})`
                                            : ''}
                                    </option>
                                ))}
                        </select>
                    </Field>
                    <Field
                        label={admissionText(lang, 'class')}
                        needed
                        error={errors.class_id}
                    >
                        <select
                            required
                            className={control}
                            {...field('class_id')}
                        >
                            <option value="">
                                {admissionText(lang, 'selectClass')}
                            </option>
                            {classes.map((item) => (
                                <option
                                    key={item.id}
                                    value={item.id}
                                    disabled={
                                        !item.is_active ||
                                        (seatsLeft(item) === 0 &&
                                            String(item.id) !== ownClass)
                                    }
                                >
                                    {seatLabel({
                                        name: item.name,
                                        seats: seatsLeft(item),
                                    })}
                                </option>
                            ))}
                        </select>
                    </Field>
                    {branches.length > 0 && (
                        <Field
                            label={admissionText(lang, 'branch')}
                            error={errors.branch_id}
                        >
                            <select className={control} {...field('branch_id')}>
                                <option value="">
                                    {admissionText(lang, 'mainBranch')}
                                </option>
                                {branches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field
                        label={admissionText(lang, 'section')}
                        needed={eligibleSections.length > 0}
                        error={
                            errors.section_id ??
                            (allFull
                                ? admissionText(lang, 'sectionsFull')
                                : undefined)
                        }
                        hint={
                            eligibleSections.length > 0
                                ? admissionText(lang, 'sectionAuto')
                                : undefined
                        }
                    >
                        <select
                            required={eligibleSections.length > 0}
                            disabled={!data.class_id}
                            className={control}
                            {...field('section_id')}
                        >
                            <option value="">
                                {admissionText(lang, 'selectSection')}
                            </option>
                            <SectionOptions
                                sections={eligibleSections}
                                ownId={ownSection}
                            />
                        </select>
                    </Field>
                </div>
            </Section>

            <Section
                icon={MapPin}
                title={copy.section4}
                help={admissionText(lang, 'addressHelp')}
            >
                <Field label={copy.address} needed error={errors.address}>
                    <textarea
                        name="address"
                        required
                        maxLength={1000}
                        className={`${control} h-auto min-h-24 py-2`}
                        value={data.address}
                        onChange={(event) =>
                            changeField('address', event.target.value)
                        }
                    />
                </Field>
            </Section>
        </div>
    );
}
