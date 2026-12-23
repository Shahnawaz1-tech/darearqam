import InputError from '@/components/input-error';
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
    hasLogin = false,
    className = 'grid min-w-0 gap-4 grid-cols-1 sm:grid-cols-2 [&>div]:min-w-0',
    lang = 'en',
}: {
    data: StudentFormData;
    errors: FormErrors;
    classes: ClassOption[];
    academicSessions: AcademicSessionOption[];
    currentAcademicSessionId: number | null;
    branches: BranchOption[];
    sections: SectionOption[];
    onChange: (key: keyof StudentFormData, value: string) => void;
    admissionNumber?: string | null;
    hasLogin?: boolean;
    className?: string;
    lang?: AdmissionLang;
}) {
    const selectedClass = classes.find(
        (item) => String(item.id) === data.class_id,
    );
    const eligibleSections = sections.filter(
        (section) =>
            String(section.class_id) === data.class_id &&
            (!section.branch_id ||
                String(section.branch_id) === data.branch_id),
    );
    const copy = admissionCopy[lang];

    const changeField = (key: keyof StudentFormData, value: string) => {
        onChange(key, value);
        if (key === 'class_id') {
            const selected = classes.find((item) => String(item.id) === value);
            const nextSections = sections.filter(
                (section) =>
                    String(section.class_id) === value &&
                    (!section.branch_id ||
                        String(section.branch_id) === data.branch_id),
            );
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
                nextSections.length === 1 ? String(nextSections[0].id) : '',
            );
        }
        if (key === 'branch_id') {
            const nextSections = sections.filter(
                (section) =>
                    String(section.class_id) === data.class_id &&
                    (!section.branch_id || String(section.branch_id) === value),
            );
            onChange(
                'section_id',
                nextSections.length === 1 ? String(nextSections[0].id) : '',
            );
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

    const sectionClass =
        'space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5';

    return (
        <div className="space-y-5">
            <section className={sectionClass}>
                <div>
                    <h3 className="font-semibold text-foreground">
                        {copy.section1}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {admissionText(lang, 'personalHelp')}
                    </p>
                </div>
                <div className={className}>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.studentName} *
                        </label>
                        <Input required maxLength={100} {...field('name')} />
                        <InputError message={errors.name} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.fatherName} *
                        </label>
                        <Input
                            required
                            maxLength={100}
                            {...field('father_name')}
                        />
                        <InputError message={errors.father_name} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.dob} *
                        </label>
                        <Input
                            required
                            type="date"
                            max={new Date().toISOString().slice(0, 10)}
                            {...field('date_of_birth')}
                        />
                        <InputError message={errors.date_of_birth} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.gender} *
                        </label>
                        <select
                            required
                            className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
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
                        <InputError message={errors.gender} />
                    </div>
                    <div>
                        <label
                            htmlFor="student-email"
                            className="mb-1.5 block text-sm font-medium"
                        >
                            {admissionText(lang, 'studentEmail')}
                        </label>
                        <Input
                            id="student-email"
                            type="email"
                            dir="ltr"
                            maxLength={150}
                            readOnly={hasLogin}
                            aria-describedby="student-email-help"
                            {...field('email')}
                        />
                        <p
                            id="student-email-help"
                            className="mt-1 text-xs text-muted-foreground"
                        >
                            {admissionText(
                                lang,
                                hasLogin
                                    ? 'studentEmailLogin'
                                    : 'studentEmailHelp',
                            )}
                        </p>
                        <InputError message={errors.email} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {admissionText(lang, 'studentPhone')}
                        </label>
                        <Input type="tel" {...field('phone')} />
                        <InputError message={errors.phone} />
                    </div>
                </div>
            </section>

            <section className={sectionClass}>
                <div>
                    <h3 className="font-semibold text-foreground">
                        {copy.section3}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {admissionText(lang, 'guardianHelp')}
                    </p>
                </div>
                <div className={className}>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {admissionText(lang, 'guardianPhone')}
                        </label>
                        <Input type="tel" {...field('guardian_phone')} />
                        <InputError message={errors.guardian_phone} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {admissionText(lang, 'relationship')}
                        </label>
                        <select
                            className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                            {...field('guardian_relationship')}
                        >
                            <option value="Father">
                                {admissionText(lang, 'father')}
                            </option>
                            <option value="Guardian">
                                {admissionText(lang, 'guardianRole')}
                            </option>
                        </select>
                        <InputError message={errors.guardian_relationship} />
                    </div>
                </div>
            </section>

            <section className={sectionClass}>
                <div>
                    <h3 className="font-semibold text-foreground">
                        {admissionText(lang, 'admissionInformation')}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {admissionText(lang, 'academicHelp')}
                    </p>
                </div>
                <div className={className}>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.admissionNumber}
                        </label>
                        <Input
                            readOnly
                            value={
                                admissionNumber ??
                                admissionText(lang, 'generatedAutomatically')
                            }
                        />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.admissionDate} *
                        </label>
                        <Input
                            required
                            type="date"
                            {...field('admission_date')}
                        />
                        <InputError message={errors.admission_date} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {admissionText(lang, 'session')} *
                        </label>
                        <select
                            required
                            className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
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
                        <InputError message={errors.academic_session_id} />
                    </div>
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {admissionText(lang, 'class')} *
                        </label>
                        <select
                            required
                            className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                            {...field('class_id')}
                        >
                            <option value="">
                                {admissionText(lang, 'selectClass')}
                            </option>
                            {classes.map((item) => (
                                <option
                                    key={item.id}
                                    value={item.id}
                                    disabled={!item.is_active}
                                >
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.class_id} />
                    </div>
                    {branches.length > 0 && (
                        <div>
                            <label className="mb-1.5 block text-sm font-medium">
                                {admissionText(lang, 'branch')}
                            </label>
                            <select
                                className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                                {...field('branch_id')}
                            >
                                <option value="">
                                    {admissionText(lang, 'mainBranch')}
                                </option>
                                {branches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>
                                        {branch.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.branch_id} />
                        </div>
                    )}
                    <div>
                        <label className="mb-1.5 block text-sm font-medium">
                            {admissionText(lang, 'section')}
                            {eligibleSections.length > 0 ? ' *' : ''}
                        </label>
                        <select
                            required={eligibleSections.length > 0}
                            disabled={!data.class_id}
                            className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                            {...field('section_id')}
                        >
                            <option value="">
                                {admissionText(lang, 'selectSection')}
                            </option>
                            {eligibleSections.map((section) => (
                                <option key={section.id} value={section.id}>
                                    {section.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.section_id} />
                    </div>
                </div>
            </section>

            <section className={sectionClass}>
                <h3 className="font-semibold text-foreground">
                    {copy.section4}
                </h3>
                <div className={className}>
                    <div className="sm:col-span-2">
                        <label className="mb-1.5 block text-sm font-medium">
                            {copy.address} *
                        </label>
                        <textarea
                            name="address"
                            required
                            maxLength={1000}
                            className="min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                            value={data.address}
                            onChange={(event) =>
                                changeField('address', event.target.value)
                            }
                        />
                        <InputError message={errors.address} />
                    </div>
                </div>
            </section>
        </div>
    );
}
