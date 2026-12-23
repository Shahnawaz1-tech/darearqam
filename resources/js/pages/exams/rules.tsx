import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { cardClass, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Rules = {
    grades: { name: string; min: number }[];
    pass_percentage: number;
    position_basis: 'class' | 'section';
};

export default function ExamRules({ rules }: { rules: Rules }) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [grades, setGrades] = useState(
        rules.grades.map((grade) => ({
            name: grade.name,
            min: String(grade.min),
        })),
    );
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

    return (
        <>
            <Head title={t('exams.rules')} />
            <main className="w-full min-w-0 p-3 sm:p-5 xl:p-6">
                <form
                    onSubmit={submit}
                    className="mx-auto flex max-w-2xl flex-col gap-4"
                >
                    <Link
                        href="/admin/exams"
                        className="inline-flex w-fit items-center gap-2 text-sm font-medium text-brand"
                    >
                        <ArrowLeft className="size-4 rtl:rotate-180" />
                        {t('exams.back')}
                    </Link>
                    <header className={cardClass}>
                        <h1 className="text-2xl font-bold">
                            {t('exams.rules')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('exams.rulesHint')}
                        </p>
                    </header>

                    <section className={`${cardClass} grid gap-2`}>
                        <div className="grid grid-cols-[1fr_7rem_auto] gap-2 text-sm font-semibold">
                            <span>{t('exams.gradeName')}</span>
                            <span>{t('exams.gradeMin')}</span>
                        </div>
                        {grades.map((grade, index) => (
                            <div
                                key={index}
                                className="grid grid-cols-[1fr_7rem_auto] gap-2"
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

                    <section className={`${cardClass} grid gap-4`}>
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

                    <Button type="submit" disabled={processing}>
                        {processing ? t('exams.saving') : t('exams.save')}
                    </Button>
                </form>
            </main>
        </>
    );
}
