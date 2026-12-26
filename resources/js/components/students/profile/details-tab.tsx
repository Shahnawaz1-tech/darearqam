import { GraduationCap, MapPin, UserRound, Users } from 'lucide-react';
import { formatDate } from '@/components/exams/shared';
import { GuardianCard } from '@/components/students/profile/guardian-card';
import {
    Facts,
    MailLink,
    Nothing,
    PhoneLink,
    Section,
} from '@/components/students/profile/shared';
import type { Details, Student } from '@/components/students/profile/types';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';

/** The admission form keeps the program in English, whatever the reader's language. */
const PROGRAMS: Record<string, TranslationKey> = {
    'Nazra Quran': 'admission.form.programNazra',
    'Hifz-ul-Quran': 'admission.form.programHifz',
    'Tajweed & Qiraat': 'admission.form.programTajweed',
    'Dars-e-Nizami': 'admission.form.programDars',
    Other: 'admission.form.other',
};

export function DetailsTab({
    student,
    details: { personal, guardians },
}: {
    student: Student;
    details: Details;
}) {
    const { t, n, locale } = useI18n();
    const word = useStatusWords();
    const program = personal.study_program;
    const ltr = (value: string | null) => value && <bdi dir="ltr">{value}</bdi>;
    const left = student.date_of_leaving !== null || personal.leaving_reason;

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            <Section title={t('myProfile.personal')} icon={UserRound}>
                <Facts
                    className="xl:grid-cols-2"
                    items={[
                        [t('studentProfile.fullName'), student.name],
                        [t('academics.nameUrdu'), student.name_ur],
                        [t('studentProfile.fatherName'), student.father_name],
                        [t('admission.form.mother'), personal.mother_name],
                        [
                            t('studentProfile.dateOfBirth'),
                            student.date_of_birth &&
                                formatDate(student.date_of_birth, locale),
                        ],
                        [
                            t('admission.form.copy.age'),
                            student.age === null ? null : n(student.age),
                        ],
                        [t('studentProfile.gender'), word(student.gender)],
                        [t('admission.form.copy.bform'), ltr(personal.b_form)],
                        [
                            t('studentProfile.bloodGroup'),
                            ltr(personal.blood_group),
                        ],
                        [t('studentProfile.nationality'), personal.nationality],
                        [t('studentProfile.religion'), personal.religion],
                        [
                            t('admission.form.copy.mark'),
                            personal.distinguishing_mark,
                        ],
                    ]}
                />
            </Section>

            <Section title={t('studentProfile.addressContact')} icon={MapPin}>
                <Facts
                    className="xl:grid-cols-2"
                    items={[
                        [
                            t('studentProfile.phone'),
                            student.phone && (
                                <PhoneLink number={student.phone} />
                            ),
                        ],
                        [
                            t('common.email'),
                            personal.email && (
                                <MailLink address={personal.email} />
                            ),
                        ],
                        [
                            t('studentProfile.emergencyContact'),
                            personal.emergency_contact && (
                                <PhoneLink
                                    number={personal.emergency_contact}
                                />
                            ),
                        ],
                        [t('studentProfile.city'), student.city],
                        [t('admission.form.copy.district'), personal.district],
                        [t('studentProfile.province'), personal.province],
                        [t('studentProfile.country'), personal.country],
                        [t('studentProfile.address'), personal.address, true],
                    ]}
                />
            </Section>

            <Section
                title={t('myProfile.guardians')}
                icon={Users}
                className="xl:col-span-2"
            >
                {guardians.length === 0 ? (
                    <Nothing
                        icon={Users}
                        title={t('studentProfile.noGuardian')}
                    />
                ) : (
                    <div className="grid gap-5 lg:grid-cols-2">
                        {guardians.map((guardian, index) => (
                            <div
                                key={guardian.id ?? index}
                                className="rounded-xl border border-border p-4"
                            >
                                <GuardianCard
                                    guardian={guardian}
                                    student={student}
                                    full
                                />
                            </div>
                        ))}
                    </div>
                )}
            </Section>

            <Section
                title={t('studentProfile.admissionStudy')}
                icon={GraduationCap}
                className="xl:col-span-2"
            >
                <Facts
                    items={[
                        [
                            t('admission.form.copy.admissionDate'),
                            student.admission_date &&
                                formatDate(student.admission_date, locale),
                        ],
                        [
                            t('studentProfile.registrationNumber'),
                            ltr(student.registration_number),
                        ],
                        [
                            t('studentProfile.wifaqNumber'),
                            ltr(personal.wifaq_registration_number),
                        ],
                        [
                            t('studentProfile.program'),
                            program && PROGRAMS[program]
                                ? t(PROGRAMS[program])
                                : (program ?? personal.department),
                        ],
                        [
                            t('admission.form.copy.previousSchool'),
                            personal.previous_school,
                        ],
                        [
                            t('admission.form.copy.previousClass'),
                            personal.previous_class,
                        ],
                        [
                            t('admission.form.copy.qualification'),
                            personal.academic_qualification,
                        ],
                        ...(left
                            ? ([
                                  [
                                      t('studentProfile.leftOn'),
                                      student.date_of_leaving &&
                                          formatDate(
                                              student.date_of_leaving,
                                              locale,
                                          ),
                                  ],
                                  [
                                      t('studentProfile.leavingReason'),
                                      personal.leaving_reason,
                                  ],
                              ] as [string, string | null][])
                            : []),
                    ]}
                />
            </Section>
        </div>
    );
}
