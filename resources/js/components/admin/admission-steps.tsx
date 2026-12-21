import { useRef, type ReactNode } from 'react';
import { Check, ChevronDown } from 'lucide-react';
import type { AppLocale } from '@/hooks/use-app-locale';
import { admissionText } from '@/components/admin/admission-form-data';

const stepKeys = ['stepPersonal', 'stepGuardian', 'stepEmergency', 'stepAddress', 'stepAcademic', 'stepAdmission', 'stepDocuments', 'stepReview'];
export const admissionLabels = (locale: AppLocale) => stepKeys.map((key) => admissionText(locale, key));

type SectionProps = { step?: number; children: ReactNode };
function StepSection({ step, index, children }: SectionProps & { index: number }) {
    return step === undefined || step === index ? <>{children}</> : null;
}
export const PersonalDetails = (props: SectionProps) => <StepSection {...props} index={0} />;
export const GuardianDetails = (props: SectionProps) => <StepSection {...props} index={1} />;
export const EmergencyContact = (props: SectionProps) => <StepSection {...props} index={2} />;
export const AddressDetails = (props: SectionProps) => <StepSection {...props} index={3} />;
export const AcademicDetails = (props: SectionProps) => <StepSection {...props} index={4} />;
export const AdmissionDetails = (props: SectionProps) => <StepSection {...props} index={5} />;
export const DocumentsUpload = (props: SectionProps) => <StepSection {...props} index={6} />;

export function AdmissionStepper({ step, locale, onStepChange }: {
    step: number;
    locale: AppLocale;
    onStepChange: (step: number) => void;
}) {
    const items = admissionLabels(locale);
    const detailsRef = useRef<HTMLDetailsElement>(null);
    const selectStep = (index: number) => {
        if (detailsRef.current) detailsRef.current.open = false;
        onStepChange(index);
    };
    const steps = (className: string) => <ol className={className}>
        {items.map((label, index) => <li key={label} aria-current={index === step ? 'step' : undefined}>
            <button type="button" disabled={index > step} onClick={() => selectStep(index)}
                className={`flex min-h-11 w-full min-w-0 items-center gap-2 rounded-lg px-2 py-2 text-start text-xs ${index === step ? 'bg-primary font-semibold text-primary-foreground' : index < step ? 'text-foreground hover:bg-muted' : 'text-muted-foreground'}`}>
                <span className={`flex size-6 shrink-0 items-center justify-center rounded-full ${index < step ? 'bg-spring-green-600 text-white' : index === step ? 'bg-white/20' : 'bg-muted'}`}>
                    {index < step ? <Check className="size-3.5" /> : index + 1}
                </span>
                <span className="min-w-0 break-words">{label}</span>
            </button>
        </li>)}
    </ol>;
    return (
        <nav aria-label={admissionText(locale, 'steps')} className="min-w-0 rounded-2xl border border-border bg-card p-3 sm:p-4">
            <div className="mb-3 flex items-center justify-between gap-2 text-sm">
                <span className="font-semibold text-foreground">{items[step]}</span>
                <span className="text-muted-foreground" dir="ltr">{step + 1} / {items.length}</span>
            </div>
            <div className="mb-3 h-1.5 overflow-hidden rounded-full bg-muted">
                <div className="h-full rounded-full bg-spring-green-600 transition-all" style={{ width: `${((step + 1) / items.length) * 100}%` }} />
            </div>
            <details ref={detailsRef} className="lg:hidden">
                <summary className="flex min-h-11 cursor-pointer items-center justify-between rounded-lg px-2 text-sm text-muted-foreground">
                    {admissionText(locale, 'steps')} <ChevronDown className="size-4" />
                </summary>
                {steps('grid grid-cols-2 gap-1.5')}
            </details>
            {steps('hidden gap-1.5 lg:grid lg:grid-cols-4 2xl:grid-cols-8')}
        </nav>
    );
}

const documentKeys: Record<string, string> = {
    has_two_photos: 'twoPhotos', has_b_form_copy: 'bFormCopy',
    has_father_cnic_copy: 'cnicCopy', has_previous_certificate: 'certificate',
};
export function documentLabel(key: string, locale: AppLocale) {
    return admissionText(locale, documentKeys[key] ?? key);
}

export function admissionFieldStep(key: string): number {
    const groups = [
        ['name', 'father_name', 'date_of_birth', 'gender', 'b_form', 'phone', 'admission_date'],
        ['mother_name', 'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'guardian_whatsapp', 'guardian_cnic', 'guardian_occupation', 'can_receive_attendance_alerts', 'create_parent_account'],
        ['emergency_contact'], ['address', 'city', 'district', 'guardian_address'],
        ['class_id', 'section_id', 'branch_id', 'academic_session_id', 'assigned_teacher_id', 'requested_class', 'capacity_override'],
        ['study_program', 'department', 'previous_school', 'previous_class', 'academic_qualification', 'monthly_fee', 'parent_declaration_accepted', 'parent_signature_name', 'declaration_date', 'status'],
        ['photo', ...Object.keys(documentKeys)],
    ];
    const index = groups.findIndex((group) => group.includes(key));
    return index < 0 ? 7 : index;
}

export function admissionAction(locale: AppLocale, action: 'previous' | 'next' | 'cancel' | 'save' | 'saving') {
    return admissionText(locale, action === 'cancel' || action === 'save' ? 'copy.' + action : action);
}

const fieldKeys: Record<string, string> = {
    name: 'copy.studentName', father_name: 'copy.fatherName', date_of_birth: 'copy.dob',
    gender: 'copy.gender', b_form: 'copy.bform', phone: 'mobileLabel', admission_date: 'copy.admissionDate',
    mother_name: 'mother', guardian_name: 'guardian', guardian_relationship: 'relationship',
    guardian_phone: 'guardianPhone', guardian_email: 'email', guardian_whatsapp: 'whatsapp',
    guardian_cnic: 'cnic', guardian_occupation: 'occupation', can_receive_attendance_alerts: 'alerts',
    emergency_contact: 'stepEmergency', address: 'copy.address', city: 'copy.city', district: 'copy.district',
    guardian_address: 'copy.address', class_id: 'class', section_id: 'section', branch_id: 'branch',
    academic_session_id: 'session', assigned_teacher_id: 'teacher', requested_class: 'copy.requestedClass',
    study_program: 'copy.department', department: 'otherDepartment', previous_school: 'copy.previousSchool',
    previous_class: 'copy.previousClass', academic_qualification: 'copy.qualification',
    monthly_fee: 'monthlyFee', parent_declaration_accepted: 'copy.section6',
    parent_signature_name: 'signatureName', declaration_date: 'declarationDate', ...documentKeys,
};

export function AdmissionReview({ data, locale, displayValues, photoName, onEdit }: {
    data: object; locale: AppLocale; displayValues: Record<string, string>;
    photoName?: string; onEdit: (step: number) => void;
}) {
    const groups = [
        ['name', 'father_name', 'date_of_birth', 'gender', 'b_form', 'phone', 'admission_date'],
        ['mother_name', 'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'guardian_whatsapp', 'guardian_cnic', 'guardian_occupation', 'can_receive_attendance_alerts'],
        ['emergency_contact'], ['address', 'city', 'district', 'guardian_address'],
        ['class_id', 'section_id', 'branch_id', 'academic_session_id', 'assigned_teacher_id', 'requested_class'],
        ['study_program', 'department', 'previous_school', 'previous_class', 'academic_qualification', 'monthly_fee', 'parent_declaration_accepted', 'parent_signature_name', 'declaration_date'],
        Object.keys(documentKeys),
    ];
    const values = data as Record<string, string>;
    const programKeys = ['programNazra', 'programHifz', 'programTajweed', 'programDars', 'other'];
    const displayValue = (key: string) => {
        if (displayValues[key]) return displayValues[key];
        if (key === 'gender' && ['male', 'female'].includes(values[key])) return admissionText(locale, 'copy.' + values[key]);
        if (key === 'study_program') {
            const program = programKeys.find((item) => admissionText('en', item) === values[key]);
            if (program) return admissionText(locale, program);
        }
        return values[key] === '1' ? admissionText(locale, 'yes') : values[key];
    };
    return <section className="min-w-0 space-y-4 rounded-2xl border border-border bg-card p-4 sm:p-6">
        <h2 className="text-lg font-semibold">{admissionLabels(locale)[7]}</h2>
        {groups.map((keys, step) => (
            <div key={step} className="min-w-0 rounded-xl border border-border p-3 sm:p-4">
                <div className="mb-3 flex items-center justify-between gap-3">
                    <h3 className="font-semibold">{admissionLabels(locale)[step]}</h3>
                    <button type="button" className="min-h-11 rounded-md px-3 text-sm font-medium text-primary hover:bg-muted" onClick={() => onEdit(step)}>{admissionText(locale, 'edit')}</button>
                </div>
                <dl className="grid gap-3 sm:grid-cols-2">
                    {keys.filter((key) => values[key] && values[key] !== '0').map((key) => (
                        <div key={key} className="min-w-0">
                            <dt className="text-xs text-muted-foreground">{admissionText(locale, fieldKeys[key] ?? key)}</dt>
                            <dd className="break-words text-sm font-medium" dir="auto">{displayValue(key)}</dd>
                        </div>
                    ))}
                    {step === 6 && photoName && <div className="min-w-0"><dt className="text-xs text-muted-foreground">{admissionText(locale, 'photo')}</dt><dd className="break-words text-sm">{photoName}</dd></div>}
                </dl>
            </div>
        ))}
    </section>;
}
