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
    course: string;
    subjects: { name: string; marks: number; total: number }[];
    /** A Wifaq result as announced: one total, no subject list. */
    announced?: {
        obtained: number | null;
        total: number | null;
        grade: string | null;
        outcome: string;
    };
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
    const form = useForm({ roll: '', reg: '' });
    const result = tab === 'internal' ? flash?.result_data : flash?.wifaq_data;
    const error = tab === 'internal' ? flash?.result_error : flash?.wifaq_error;
    const got = result?.subjects.reduce((sum, s) => sum + s.marks, 0) ?? 0;
    const max = result?.subjects.reduce((sum, s) => sum + s.total, 0) ?? 0;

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
            <div role="tabpanel" className="grid gap-6 md:grid-cols-2">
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
                            <p className="text-sm text-sage">
                                {t('madrasa.father')}: {result.father} ·{' '}
                                {result.course}
                            </p>
                            {result.announced ? (
                                <dl className="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-forest/8 p-3 text-center text-forest">
                                    {[
                                        [
                                            t('madrasa.marks'),
                                            result.announced.obtained === null
                                                ? '—'
                                                : `${result.announced.obtained} / ${result.announced.total ?? '—'}`,
                                        ],
                                        [
                                            t('wifaq.grade'),
                                            result.announced.grade ?? '—',
                                        ],
                                        [
                                            t('wifaq.result'),
                                            result.announced.outcome,
                                        ],
                                    ].map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-xs text-sage">
                                                {label}
                                            </dt>
                                            <dd className="font-bold">
                                                <bdi>{value}</bdi>
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            ) : (
                                <>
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
                                            {result.subjects.map((s) => (
                                                <tr
                                                    key={s.name}
                                                    className="border-b border-forest/5"
                                                >
                                                    <td className="py-2">
                                                        {s.name}
                                                    </td>
                                                    <td className="py-2 text-center font-semibold">
                                                        {s.marks}
                                                    </td>
                                                    <td className="py-2 text-center text-sage">
                                                        {s.total}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    <p
                                        className="mt-4 rounded-lg bg-forest/8 p-3 text-center font-bold text-forest"
                                        dir="ltr"
                                    >
                                        {got} / {max} ·{' '}
                                        {max
                                            ? ((got / max) * 100).toFixed(1)
                                            : 0}
                                        %
                                    </p>
                                </>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
