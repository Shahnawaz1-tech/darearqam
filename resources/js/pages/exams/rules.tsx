import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { cardClass, inputClass, type Rules } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export default function ExamRules({ rules }: { rules: Rules }) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [grades, setGrades] = useState(
        rules.grades.map((grade) => ({
            name: grade.name,
            min: String(grade.min),
        })),
    );
    const [previousGrades, setPreviousGrades] = useState<typeof grades | null>(null);
    const [pass, setPass] = useState(String(rules.pass_percentage));
    const [basis, setBasis] = useState(rules.position_basis);
    const [processing, setProcessing] = useState(false);
    const gradeError = Object.entries(errors).find(([key]) =>
        key.startsWith('grades'),
    )?.[1];

    function submit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.patch(
            '/admin/exams/rules',
            { grades, pass_percentage: pass, position_basis: basis },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const flash = page.props.flash as { success?: string };
                    if (flash?.success) toast.success(flash.success);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    // The scale as it will read, highest first, whatever order it is typed in.
    const scale = grades
        .filter((grade) => grade.name.trim() !== '' && grade.min !== '')
        .map((grade) => ({ name: grade.name, min: Number(grade.min) }))
        .sort((one, two) => two.min - one.min);

    return (
        <AdminPageContent className="max-w-5xl space-y-4">
            <Head title={t('exams.rules')} />
            <Link
                href="/admin/exams"
                className="inline-flex w-fit items-center gap-2 text-sm font-medium text-brand-ink hover:underline"
            >
                <ArrowLeft
                    aria-hidden="true"
                    className="size-4 rtl:rotate-180"
                />
                {t('exams.back')}
            </Link>
            <AdminPageHeader
                title={t('exams.rules')}
                description={t('exams.rulesHint')}
            />
            <form onSubmit={submit} className="grid items-start gap-4">
                <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                    <section className={`${cardClass} grid gap-2`}>
                        <h2 className="font-semibold">
                            {t('exams.gradeScale')}
                        </h2>
                        <p className="mb-2 text-sm text-muted-foreground">
                            {t('exams.gradeScaleHint')}
                        </p>
                        <div className="mb-2 grid gap-2 rounded-lg border border-border bg-muted/30 p-3">
                            <p className="text-sm text-muted-foreground">{t('exams.madrasaGradePresetHint')}</p>
                            <div className="flex flex-wrap gap-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => {
                                    setPreviousGrades(grades);
                                    setGrades([
                                        { name: 'ممتاز', min: '90' },
                                        { name: 'جید جداً', min: '80' },
                                        { name: 'جید', min: '70' },
                                        { name: 'مقبول', min: '50' },
                                        { name: 'راسب', min: '0' },
                                    ]);
                                }}>
                                    {t('exams.madrasaGradePreset')}
                                </Button>
                                {previousGrades && <Button type="button" variant="ghost" size="sm" onClick={() => {
                                    setGrades(previousGrades);
                                    setPreviousGrades(null);
                                }}>{t('exams.undoGradePreset')}</Button>}
                            </div>
                        </div>
                        <div className="grid grid-cols-[minmax(0,1fr)_minmax(4rem,6rem)_auto] gap-2 text-sm font-semibold">
                            <span>{t('exams.gradeName')}</span>
                            <span>{t('exams.gradeMin')}</span>
                        </div>
                        {grades.map((grade, index) => (
                            <div
                                key={index}
                                className="grid grid-cols-[minmax(0,1fr)_minmax(4rem,6rem)_auto] gap-2"
                            >
                                <input
                                    // Keeps "A+" from reading "+A" on an Urdu page.
                                    dir="auto"
                                    className={inputClass}
                                    aria-label={t('exams.gradeName')}
                                    required
                                    maxLength={40}
                                    value={grade.name}
                                    onChange={(event) =>
                                        setGrades(
                                            grades.map((item, at) =>
                                                at === index
                                                    ? {
                                                          ...item,
                                                          name: event.target
                                                              .value,
                                                      }
                                                    : item,
                                            ),
                                        )
                                    }
                                />
                                <input
                                    type="number"
                                    min={0}
                                    max={100}
                                    step="0.01"
                                    className={inputClass}
                                    aria-label={t('exams.gradeMin')}
                                    required
                                    value={grade.min}
                                    onChange={(event) =>
                                        setGrades(
                                            grades.map((item, at) =>
                                                at === index
                                                    ? {
                                                          ...item,
                                                          min: event.target
                                                              .value,
                                                      }
                                                    : item,
                                            ),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    aria-label={`${t('exams.remove')}: ${grade.name}`}
                                    disabled={grades.length <= 2}
                                    onClick={() =>
                                        setGrades(
                                            grades.filter(
                                                (_, at) => at !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                        <InputError message={gradeError} />
                        {grades.length < 12 && (
                            <Button
                                type="button"
                                variant="outline"
                                className="w-fit"
                                onClick={() =>
                                    setGrades([
                                        ...grades,
                                        { name: '', min: '' },
                                    ])
                                }
                            >
                                <Plus className="size-4" />
                                {t('exams.addGrade')}
                            </Button>
                        )}
                    </section>

                    <div className="grid gap-4">
                        <section className={`${cardClass} grid gap-4`}>
                            <h2 className="font-semibold">
                                {t('exams.passAndPositions')}
                            </h2>
                            <label className="grid gap-1 text-sm font-medium">
                                {t('exams.passPercentage')}
                                <input
                                    type="number"
                                    min={0}
                                    max={100}
                                    step="0.01"
                                    required
                                    className={inputClass}
                                    value={pass}
                                    onChange={(event) =>
                                        setPass(event.target.value)
                                    }
                                />
                                <span className="text-xs font-normal text-muted-foreground">
                                    {t('exams.passPercentageHint')}
                                </span>
                                <InputError message={errors.pass_percentage} />
                            </label>
                            <label className="grid gap-1 text-sm font-medium">
                                {t('exams.positionBasis')}
                                <select
                                    className={inputClass}
                                    value={basis}
                                    onChange={(event) =>
                                        setBasis(
                                            event.target
                                                .value as Rules['position_basis'],
                                        )
                                    }
                                >
                                    <option value="class">
                                        {t('exams.perClass')}
                                    </option>
                                    <option value="section">
                                        {t('exams.perSection')}
                                    </option>
                                </select>
                                <InputError message={errors.position_basis} />
                            </label>
                        </section>

                        {scale.length > 0 && (
                            <section className={cardClass}>
                                <h2 className="mb-2 font-semibold">
                                    {t('exams.gradePreview')}
                                </h2>
                                <ul className="divide-y divide-border text-sm">
                                    {scale.map((grade, index) => (
                                        <li
                                            key={index}
                                            className="flex justify-between gap-3 py-2"
                                        >
                                            <bdi className="font-medium">
                                                {grade.name}
                                            </bdi>
                                            <span className="text-muted-foreground tabular-nums">
                                                {index === scale.length - 1 &&
                                                index > 0
                                                    ? t('exams.gradeBelow', {
                                                          to: String(
                                                              scale[index - 1]
                                                                  .min,
                                                          ),
                                                      })
                                                    : t('exams.gradeRange', {
                                                          from: String(
                                                              grade.min,
                                                          ),
                                                          to: String(
                                                              index === 0
                                                                  ? 100
                                                                  : scale[
                                                                        index -
                                                                            1
                                                                    ].min,
                                                          ),
                                                      })}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </div>
                </div>
                <Button
                    type="submit"
                    className="w-full sm:w-fit"
                    disabled={processing}
                >
                    {processing ? t('exams.saving') : t('exams.save')}
                </Button>
            </form>
        </AdminPageContent>
    );
}
