import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useI18n } from '@/lib/i18n';
import { internal, wifaq } from '@/routes/results';
import type { Site } from './types';
import { BTN_PRIMARY, FIELD, Tabs } from './ui';

interface Result {
    name: string;
    father: string;
    /** The class and section, or the darja of Wifaq. */
    course: string;
    exam: string;
    session: string | null;
    subjects: {
        name: string;
        marks: number | null;
        total: number;
        absent: boolean;
    }[];
    obtained: number | null;
    total: number | null;
    percent: number | null;
    grade: string | null;
    status: 'pass' | 'fail' | 'incomplete' | null;
    /** The word Wifaq used for its result. */
    outcome: string | null;
}

export default function Results({ site }: { site: Site }) {
    const { t } = useI18n();
    const { flash } = usePage<{
        flash: {
            result_data?: Result;
            result_error?: string;
            wifaq_data?: Result;
            wifaq_error?: string;
        };
    }>().props;
    const [tab, setTab] = useState<'internal' | 'wifaq'>('internal');
    const form = useForm({ roll: '', reg: '', year: '' });
    const result = tab === 'internal' ? flash?.result_data : flash?.wifaq_data;
    const error = tab === 'internal' ? flash?.result_error : flash?.wifaq_error;
    const facts: [string, string | null][] = result
        ? [
              [t('madrasa.father'), result.father],
              [
                  t(tab === 'wifaq' ? 'wifaq.darja' : 'familyResults.class'),
                  result.course,
              ],
              [
                  t(
                      tab === 'wifaq'
                          ? 'madrasa.wifaqYear'
                          : 'familyResults.session',
                  ),
                  result.session,
              ],
          ]
        : [];
    const outcome =
        result?.outcome ??
        (result?.status
            ? t(
                  result.status === 'incomplete'
                      ? 'exams.incompleteResult'
                      : `exams.${result.status}`,
              )
            : null);
    const totals: [string, string | null][] = result
        ? [
              [
                  t('madrasa.total'),
                  result.obtained === null
                      ? null
                      : `${result.obtained} / ${result.total ?? '—'}`,
              ],
              [
                  t('exams.percentage'),
                  result.percent === null ? null : `${result.percent}%`,
              ],
              [t('exams.grade'), result.grade],
              [t('exams.result'), outcome],
          ]
        : [];

    function submit(event: FormEvent) {
        event.preventDefault();
        const address =
            site.base === '/madrasa'
                ? (tab === 'internal' ? internal : wifaq).url()
                : `${site.base}/results/${tab}`;
        form.post(address, {
            preserveScroll: true,
        });
    }

    return (
        <div className="mx-auto max-w-4xl">
            <Tabs
                value={tab}
                onChange={setTab}
                options={[
                    { value: 'internal', label: t('madrasa.internalExam') },
                    { value: 'wifaq', label: t('madrasa.wifaqExam') },
                ]}
            />
            <div
                role="tabpanel"
                className={`grid items-start gap-6 ${result || error ? 'md:grid-cols-2' : 'mx-auto max-w-md'}`}
            >
                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-2xl border border-forest/10 bg-white p-6"
                >
                    {(['roll', 'reg'] as const).map((key) => (
                        <div key={key}>
                            <label
                                htmlFor={`result-${key}`}
                                className="mb-1 block text-sm font-semibold"
                            >
                                {t(`madrasa.${key}`)}
                            </label>
                            <input
                                id={`result-${key}`}
                                dir="ltr"
                                required
                                maxLength={30}
                                autoComplete="off"
                                value={form.data[key]}
                                onChange={(e) =>
                                    form.setData(key, e.target.value)
                                }
                                className={FIELD}
                            />
                            {form.errors[key] && (
                                <p
                                    role="alert"
                                    className="mt-1 text-sm text-red-700"
                                >
                                    {form.errors[key]}
                                </p>
                            )}
                        </div>
                    ))}
                    {tab === 'wifaq' && (
                        <div>
                            <label
                                htmlFor="result-year"
                                className="mb-1 block text-sm font-semibold"
                            >
                                {t('madrasa.wifaqYearOptional')}
                            </label>
                            <input
                                id="result-year"
                                dir="ltr"
                                type="number"
                                inputMode="numeric"
                                min={1440}
                                max={1500}
                                placeholder="1448"
                                value={form.data.year}
                                onChange={(e) =>
                                    form.setData('year', e.target.value)
                                }
                                className={FIELD}
                            />
                            {form.errors.year && (
                                <p
                                    role="alert"
                                    className="mt-1 text-sm text-red-700"
                                >
                                    {form.errors.year}
                                </p>
                            )}
                        </div>
                    )}
                    <button
                        type="submit"
                        disabled={form.processing}
                        className={`${BTN_PRIMARY} w-full`}
                    >
                        {t('madrasa.showResult')}
                    </button>
                </form>
                <div aria-live="polite">
                    {error && (
                        <p
                            role="alert"
                            className="rounded-xl border border-red-200 bg-red-50 p-5 text-red-700"
                        >
                            {error}
                        </p>
                    )}
                    {result && (
                        <div className="overflow-x-auto rounded-2xl border border-forest/10 bg-white p-6">
                            <h3 className="text-lg font-bold text-forest">
                                {result.name}
                            </h3>
                            <p className="font-medium text-forest">
                                <bdi>{result.exam}</bdi>
                            </p>
                            <dl className="mt-3 grid gap-x-4 gap-y-1 text-sm">
                                {facts.map(([label, value]) => (
                                    <div key={label} className="flex gap-2">
                                        <dt className="text-sage">{label}:</dt>
                                        <dd className="min-w-0 break-words">
                                            <bdi>{value || '—'}</bdi>
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                            {result.subjects.length > 0 && (
                                <table className="mt-4 w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-forest/10">
                                            <th className="py-2 text-start">
                                                {t('madrasa.subjectName')}
                                            </th>
                                            <th className="py-2">
                                                {t('madrasa.marks')}
                                            </th>
                                            <th className="py-2">
                                                {t('madrasa.total')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {result.subjects.map((s, index) => (
                                            <tr
                                                key={index}
                                                className="border-b border-forest/5"
                                            >
                                                <td className="py-2">
                                                    <bdi>{s.name}</bdi>
                                                </td>
                                                <td className="py-2 text-center font-semibold">
                                                    {s.absent
                                                        ? t('exams.absent')
                                                        : (s.marks ?? '—')}
                                                </td>
                                                <td className="py-2 text-center text-sage">
                                                    {s.total}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                            <dl className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-forest/8 p-3 text-center text-forest">
                                {totals.map(([label, value]) => (
                                    <div key={label}>
                                        <dt className="text-xs text-sage">
                                            {label}
                                        </dt>
                                        <dd className="font-bold">
                                            <bdi>{value || '—'}</bdi>
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
