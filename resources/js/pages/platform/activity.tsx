import { Head } from '@inertiajs/react';
import {
    EmptyCard,
    Field,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import {
    ClearFilters,
    FilterCard,
    SearchBox,
    SelectBox,
    useFilters,
} from '@/components/finance/page';
import { LogList, type LogEntry } from '@/components/platform/history';
import { PlatformPage } from '@/components/platform/shared';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { activity } from '@/routes/platform';

type Filters = { search: string; group: string; from: string; to: string };

const NONE: Filters = { search: '', group: '', from: '', to: '' };

export default function PlatformActivity({
    rows,
    groups,
    filters,
}: {
    rows: Paginated<LogEntry>;
    groups: string[];
    filters: Filters;
}) {
    const { t, n } = useI18n();
    const list = useFilters(activity.url(), filters);
    const { chosen } = list;
    const filtered = Object.values(filters).some((value) => value !== '');

    useRefresh(60000, ['rows']);

    return (
        <>
            <Head title={t('platform.activity.title')} />
            <PlatformPage
                title={t('platform.activity.title')}
                description={t('platform.activity.description')}
            >
                <FilterCard loading={list.loading}>
                    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        <SearchBox
                            value={chosen.search}
                            placeholder={t('platform.activity.search')}
                            onType={list.type}
                        />
                        <SelectBox
                            label={t('platform.activity.about')}
                            all={t('madrasa.all')}
                            value={chosen.group}
                            options={groups.map((group) => ({
                                value: group,
                                label: t(
                                    `platform.activity.group.${group}` as TranslationKey,
                                ),
                            }))}
                            onChange={(group) => list.apply({ group })}
                        />
                    </div>
                    <div className="flex flex-wrap items-end gap-2">
                        <div className="grid min-w-0 flex-1 grid-cols-1 gap-2 min-[360px]:grid-cols-2 sm:max-w-sm">
                            <Field label={t('platform.activity.from')}>
                                <input
                                    type="date"
                                    min="2000-01-01"
                                    max={chosen.to || undefined}
                                    className={inputClass}
                                    value={chosen.from}
                                    onChange={(event) =>
                                        list.later({
                                            from: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field label={t('platform.activity.to')}>
                                <input
                                    type="date"
                                    min={chosen.from || '2000-01-01'}
                                    className={inputClass}
                                    value={chosen.to}
                                    onChange={(event) =>
                                        list.later({
                                            to: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                        </div>
                        {filtered && (
                            <ClearFilters onClear={() => list.apply(NONE)} />
                        )}
                    </div>
                </FilterCard>

                {rows.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filtered
                                ? 'finance.noMatches'
                                : 'platform.noHistory',
                        )}
                    </EmptyCard>
                ) : (
                    <section
                        aria-busy={list.loading}
                        className={`${cardClass} transition-opacity ${list.loading ? 'opacity-60' : ''}`}
                    >
                        <p className="text-sm text-muted-foreground">
                            {t('platform.activity.count', {
                                count: n(rows.total),
                            })}
                        </p>
                        <LogList entries={rows.data} />
                    </section>
                )}
                <Pager links={rows.links} />
            </PlatformPage>
        </>
    );
}
