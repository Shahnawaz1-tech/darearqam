import { Check, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import {
    FatherIsGuardian,
    FieldGrid,
    PaperInputs,
    inputName,
    isAsked,
    showFirstError,
    useFieldWords,
    useFileCheck,
    useFormCheck,
    type FormSection,
    type Paper,
} from '@/components/admissions/form';
import { WEBSITE } from '@/components/admissions/skins';
import { useAdmissionForm } from '@/components/admissions/use-admission-form';
import Chrome from '@/components/madrasa/chrome';
import PageHeader from '@/components/madrasa/page-header';
import type { Site } from '@/components/madrasa/types';
import {
    BTN_OUTLINE,
    BTN_PRIMARY,
    SmartLink,
    useDateFormat,
} from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type Declaration = { key: string; text: string };
type Props = {
    site: Site;
    open: boolean;
    closed: {
        reason: 'not_yet' | 'over' | 'full' | null;
        opens_on: string | null;
        message: string;
    } | null;
    sections: FormSection[];
    documents: Paper[];
    documentsRequired: boolean;
    instructions: string;
    rules: string;
    closesOn: string | null;
    declarations: Declaration[];
    maxTotalBytes: number;
};

export default function Apply(props: Props) {
    const { t } = useI18n();

    return (
        <Chrome site={props.site} title={t('apply.title')}>
            <PageHeader title={t('apply.title')} />
            <div className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
                <p className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-ivory p-4">
                    <span>{t('apply.haveNumber')}</span>
                    <SmartLink
                        href="/madrasa/apply/status"
                        className={BTN_OUTLINE}
                    >
                        {t('apply.check')}
                    </SmartLink>
                </p>
                {props.open ? <Wizard {...props} /> : <Closed {...props} />}
            </div>
        </Chrome>
    );
}

function Closed({ closed }: Props) {
    const { t } = useI18n();
    const formatDate = useDateFormat();
    const day = formatDate(closed?.opens_on ?? null);

    return (
        <div className="rounded-2xl border border-forest/10 p-8 text-center">
            <p className="text-lg font-semibold">
                {closed?.reason === 'not_yet' && day
                    ? t('apply.opensOn', { date: day })
                    : closed?.reason === 'over'
                      ? t('apply.over')
                      : closed?.reason === 'full'
                        ? t('apply.full')
                        : t('apply.closed')}
            </p>
            {closed?.message && (
                <p dir="auto" className="mt-3 whitespace-pre-line">
                    {closed.message}
                </p>
            )}
            <SmartLink
                href="/madrasa/page/contact"
                className={`${BTN_PRIMARY} mt-5`}
            >
                {t('apply.contact')}
            </SmartLink>
        </div>
    );
}

/** One part of the form at a time, then everything once more before it is sent. */
function Wizard({
    site,
    sections,
    documents,
    documentsRequired,
    instructions,
    rules,
    closesOn,
    declarations,
    maxTotalBytes,
}: Props) {
    const { t } = useI18n();
    const words = useFieldWords();
    const formatDate = useDateFormat();
    const form = useAdmissionForm(sections);
    const checkFields = useFormCheck();
    const checkFiles = useFileCheck(documents, maxTotalBytes);
    const [step, setStep] = useState(0);
    const [agreed, setAgreed] = useState<Record<string, boolean>>({});
    const [website, setWebsite] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    const moved = useRef(false);
    const paperStep = documents.length > 0 ? sections.length : -1;
    const review = sections.length + (documents.length > 0 ? 1 : 0);
    const titles = [
        ...sections.map(words.title),
        ...(documents.length > 0 ? [t('apply.documents')] : []),
        t('apply.review'),
    ];
    const section = sections[step];

    useEffect(() => {
        // Readers on a phone and with a screen reader start at the top of the new part.
        if (moved.current) heading.current?.focus();
        moved.current = true;
    }, [step]);

    function errorsOf(index: number): Record<string, string> {
        if (index === paperStep) {
            const missing = documentsRequired
                ? documents.filter(
                      (paper) =>
                          paper.required &&
                          !form.data.uploads[`documents.${paper.id}`],
                  )
                : [];

            return {
                ...Object.fromEntries(
                    missing.map((paper) => [
                        `documents.${paper.id}`,
                        t('apply.fileNeeded'),
                    ]),
                ),
                ...checkFiles([], form.data.uploads),
            };
        }
        const fields = sections[index] ? form.fields(sections[index]) : [];
        const names = fields.map(inputName);

        return {
            ...checkFields(fields, form.data),
            ...Object.fromEntries(
                Object.entries(checkFiles(fields, form.data.uploads)).filter(
                    ([name]) => names.includes(name),
                ),
            ),
        };
    }

    /** The part of the form that a server message belongs to. */
    function stepOf(names: string[]): number {
        const at = sections.findIndex((part) =>
            part.fields.some((field) =>
                names.some(
                    (name) =>
                        name === inputName(field) ||
                        name.startsWith(`${inputName(field)}.`),
                ),
            ),
        );
        if (at >= 0) return at;

        return paperStep >= 0 &&
            names.some((name) => name.startsWith('documents'))
            ? paperStep
            : review;
    }

    function go(to: number) {
        form.setErrors({});
        setStep(to);
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (step < review) {
            const errors = errorsOf(step);
            form.setErrors(errors);
            if (Object.keys(errors).length > 0) showFirstError();
            else go(step + 1);

            return;
        }
        // Someone may have gone back and emptied an answer.
        for (let index = 0; index < review; index++) {
            const errors = errorsOf(index);
            if (Object.keys(errors).length > 0) {
                setStep(index);
                form.setErrors(errors);
                showFirstError();

                return;
            }
        }
        const missing = declarations.filter((item) => !agreed[item.key]);
        if (missing.length > 0) {
            form.setErrors(
                Object.fromEntries(
                    missing.map((item) => [
                        `declarations.${item.key}`,
                        t('apply.agreeNeeded'),
                    ]),
                ),
            );
            showFirstError();

            return;
        }
        form.send(
            'post',
            `${site.base}/apply`,
            {
                website,
                declarations: Object.fromEntries(
                    declarations.map((item) => [item.key, '1']),
                ),
            },
            (errors) => setStep(stepOf(Object.keys(errors))),
        );
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            <nav aria-label={t('apply.steps')}>
                <p className="mb-2 text-sm font-semibold text-sage">
                    {t('apply.stepOf', {
                        step: step + 1,
                        total: titles.length,
                    })}
                </p>
                <div
                    className="h-2 overflow-hidden rounded-full bg-forest/10"
                    aria-hidden="true"
                >
                    <div
                        className="h-full rounded-full bg-forest transition-[width] duration-300 motion-reduce:transition-none"
                        style={{
                            width: `${((step + 1) / titles.length) * 100}%`,
                        }}
                    />
                </div>
                <ol className="mt-3 hidden flex-wrap gap-x-4 gap-y-2 text-sm sm:flex">
                    {titles.map((title, index) => (
                        <li
                            key={index}
                            aria-current={index === step ? 'step' : undefined}
                            className={`flex items-center gap-1.5 ${index === step ? 'font-bold text-forest' : 'text-sage'}`}
                        >
                            {index < step ? (
                                <>
                                    <Check
                                        className="size-4 text-forest"
                                        aria-hidden="true"
                                    />
                                    <button
                                        type="button"
                                        disabled={form.processing}
                                        className="min-h-8 underline-offset-4 hover:underline"
                                        onClick={() => go(index)}
                                    >
                                        {title}
                                    </button>
                                </>
                            ) : (
                                title
                            )}
                        </li>
                    ))}
                </ol>
            </nav>
            {step === 0 && (instructions || rules || closesOn) && (
                <div className="space-y-3 rounded-2xl border border-gold/50 bg-white p-4 sm:p-6">
                    {closesOn && (
                        <p className="font-semibold">
                            {t('apply.closesOn', {
                                date: formatDate(closesOn),
                            })}
                        </p>
                    )}
                    {instructions && (
                        <p dir="auto" className="whitespace-pre-line">
                            {instructions}
                        </p>
                    )}
                    {rules && (
                        <details>
                            <summary className="min-h-11 cursor-pointer py-2 font-semibold text-forest">
                                {t('apply.rules')}
                            </summary>
                            <p dir="auto" className="whitespace-pre-line">
                                {rules}
                            </p>
                        </details>
                    )}
                </div>
            )}
            <section className="min-w-0 rounded-2xl border border-forest/10 bg-ivory p-4 sm:p-6">
                <h2
                    ref={heading}
                    tabIndex={-1}
                    className="mb-4 scroll-mt-28 text-lg font-bold text-forest outline-none"
                >
                    {titles[step]}
                </h2>
                {section && (
                    <>
                        {section.note && (
                            <p
                                dir="auto"
                                className="mb-4 text-sm whitespace-pre-line text-sage"
                            >
                                {section.note}
                            </p>
                        )}
                        {form.asksGuardian(section) && (
                            <FatherIsGuardian
                                checked={form.isFather}
                                onChange={form.setIsFather}
                            />
                        )}
                        <FieldGrid
                            fields={form.fields(section)}
                            data={form.data}
                            errors={form.errors}
                            skin={WEBSITE}
                            onAnswer={form.answer}
                            onFile={form.upload}
                        />
                    </>
                )}
                {step === paperStep && (
                    <>
                        {!documentsRequired && (
                            <p className="mb-4 text-sm text-sage">
                                {t('apply.documentsHint')}
                            </p>
                        )}
                        <PaperInputs
                            papers={documents}
                            required={documentsRequired}
                            uploads={form.data.uploads}
                            errors={form.errors}
                            skin={WEBSITE}
                            onFile={form.upload}
                        />
                    </>
                )}
                {step === review && (
                    <>
                        <p className="mb-4 text-sm text-sage">
                            {t('apply.reviewHint')}
                        </p>
                        <Review
                            sections={sections}
                            documents={documents}
                            form={form}
                            onChange={go}
                            paperStep={paperStep}
                        />
                        {declarations.length > 0 && (
                            <fieldset className="mt-6 space-y-2">
                                <legend className="mb-2 font-bold text-forest">
                                    {t('apply.declaration')}
                                </legend>
                                {declarations.map((item) => {
                                    const name = `declarations.${item.key}`;
                                    const error = form.errors[name];

                                    return (
                                        <div key={item.key}>
                                            <label className="flex min-h-11 cursor-pointer items-start gap-3 py-2">
                                                <input
                                                    type="checkbox"
                                                    className="mt-0.5 size-5 shrink-0"
                                                    checked={
                                                        agreed[item.key] ??
                                                        false
                                                    }
                                                    aria-invalid={!!error}
                                                    onChange={(event) => {
                                                        setAgreed({
                                                            ...agreed,
                                                            [item.key]:
                                                                event.target
                                                                    .checked,
                                                        });
                                                        form.setErrors({
                                                            ...form.errors,
                                                            [name]: undefined,
                                                        });
                                                    }}
                                                />
                                                <span
                                                    dir="auto"
                                                    className="whitespace-pre-line"
                                                >
                                                    {item.text}
                                                </span>
                                            </label>
                                            {error && (
                                                <p
                                                    role="alert"
                                                    className="text-sm text-red-700"
                                                >
                                                    {error}
                                                </p>
                                            )}
                                        </div>
                                    );
                                })}
                            </fieldset>
                        )}
                    </>
                )}
            </section>
            {/* Honeypot: hidden from people and screen readers. */}
            <input
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                aria-hidden="true"
                value={website}
                onChange={(event) => setWebsite(event.target.value)}
                className="hidden"
            />
            <p className="text-sm text-sage">{t('apply.privacy')}</p>
            {Object.values(form.errors).some(Boolean) && (
                <p
                    role="alert"
                    className="rounded-lg bg-red-50 p-3 text-red-700"
                >
                    {t('apply.checkFields')}
                </p>
            )}
            <div className="flex flex-wrap justify-between gap-3">
                {step > 0 ? (
                    <button
                        type="button"
                        disabled={form.processing}
                        className={BTN_OUTLINE}
                        onClick={() => go(step - 1)}
                    >
                        <ChevronLeft
                            className="size-4 rtl:rotate-180"
                            aria-hidden="true"
                        />
                        {t('apply.back')}
                    </button>
                ) : (
                    <span />
                )}
                <button
                    type="submit"
                    disabled={form.processing}
                    className={`${BTN_PRIMARY} min-w-36`}
                >
                    {step < review ? (
                        <>
                            {t('apply.next')}
                            <ChevronRight
                                className="size-4 rtl:rotate-180"
                                aria-hidden="true"
                            />
                        </>
                    ) : form.processing ? (
                        form.progress !== null ? (
                            t('apply.uploading', { percent: form.progress })
                        ) : (
                            t('madrasa.sending')
                        )
                    ) : (
                        t('apply.send')
                    )}
                </button>
            </div>
        </form>
    );
}

function Review({
    sections,
    documents,
    form,
    paperStep,
    onChange,
}: {
    sections: FormSection[];
    documents: Paper[];
    form: ReturnType<typeof useAdmissionForm>;
    paperStep: number;
    onChange: (step: number) => void;
}) {
    const { t } = useI18n();
    const words = useFieldWords();
    const formatDate = useDateFormat();
    const { answers, uploads } = form.data;
    const part = (
        title: string,
        index: number,
        rows: { label: string; value: string; latin?: boolean }[],
    ) => (
        <div key={index} className="rounded-xl bg-white p-4">
            <div className="mb-2 flex items-center justify-between gap-3">
                <h3 className="font-bold">{title}</h3>
                <button
                    type="button"
                    disabled={form.processing}
                    className="min-h-11 px-2 text-sm font-semibold text-forest underline underline-offset-4"
                    onClick={() => onChange(index)}
                >
                    {t('apply.change')}
                    <span className="sr-only"> {title}</span>
                </button>
            </div>
            <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                {rows.map((row) => (
                    <div key={row.label} className="min-w-0">
                        <dt className="text-sage">{row.label}</dt>
                        <dd className="font-semibold break-words whitespace-pre-line">
                            <bdi dir={row.latin ? 'ltr' : undefined}>
                                {row.value || '—'}
                            </bdi>
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );

    return (
        <div className="space-y-3">
            {sections.map((section, index) =>
                part(words.title(section), index, [
                    ...(form.asksGuardian(section) && form.isFather
                        ? [
                              {
                                  label: t('apply.guardian_name'),
                                  value: t('apply.theFather'),
                              },
                          ]
                        : []),
                    ...form
                        .fields(section)
                        .filter((field) => isAsked(field, answers))
                        .map((field) => ({
                            label: words.label(field),
                            value:
                                field.type === 'file'
                                    ? (uploads[inputName(field)]?.name ?? '')
                                    : field.type === 'date'
                                      ? formatDate(
                                            String(answers[field.key]) || null,
                                        )
                                      : words.said(field, answers[field.key]),
                            latin: [
                                'mobile',
                                'phone',
                                'cnic',
                                'email',
                            ].includes(field.type),
                        })),
                ]),
            )}
            {paperStep >= 0 &&
                part(
                    t('apply.documents'),
                    paperStep,
                    documents.map((paper) => ({
                        label: paper.name,
                        value:
                            uploads[`documents.${paper.id}`]?.name ??
                            (paper.required ? t('apply.bringLater') : ''),
                    })),
                )}
        </div>
    );
}
