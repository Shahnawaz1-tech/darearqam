import { Filters, type FilterField } from '@/components/academics/filters';
import {
    STATUSES,
    type Choices,
    type FilterValues,
} from '@/components/miqdar/types';
import { useI18n } from '@/lib/i18n';

export type FilterName = Exclude<keyof FilterValues, 'from' | 'to'>;

const ALL: FilterName[] = [
    'session',
    'department',
    'branch',
    'class',
    'section',
    'subject',
    'teacher',
    'status',
];

/** The filters of the module. Each list offers only what fits the ones before it. */
export function MiqdarFilters({
    url,
    values,
    choices,
    without = [],
    period = false,
    day = false,
    keep,
    more = [],
}: {
    url: string;
    values: FilterValues & Record<string, string>;
    choices: Choices;
    without?: FilterName[];
    /** From one day to another. */
    period?: boolean;
    /** The state on one day. */
    day?: boolean;
    keep?: Record<string, string>;
    more?: FilterField[];
}) {
    const { t } = useI18n();
    const classes = choices.classes.filter(
        (item) =>
            values.department === '' ||
            item.department_id === Number(values.department),
    );
    const subjects = choices.subjects.filter(
        (item) =>
            values.class === '' ||
            item.class_ids.includes(Number(values.class)),
    );
    const sections =
        choices.classes.find((item) => String(item.id) === values.class)
            ?.sections ?? [];
    const lists: Record<FilterName, Omit<FilterField, 'name'>> = {
        session: {
            label: t('academics.session'),
            options: named(choices.sessions),
            clears: ['class', 'section', 'subject'],
            required: true,
        },
        department: {
            label: t('academics.department'),
            options: named(choices.departments),
            clears: ['class', 'section'],
        },
        branch: {
            label: t('academics.branch'),
            options: named(choices.branches),
            clears: ['class', 'section'],
        },
        class: {
            label: t('classwork.class'),
            options: named(classes),
            clears: ['section'],
        },
        section: {
            label: t('classwork.section'),
            options: named(sections),
        },
        subject: {
            label: t('miqdar.subject'),
            options: named(subjects),
        },
        teacher: {
            label: t('academics.teacher'),
            options: named(choices.teachers),
        },
        status: {
            label: t('miqdar.statusLabel'),
            options: STATUSES.map((status) => ({
                value: status,
                label: t(`miqdar.status.${status}`),
            })),
        },
    };
    const fields: FilterField[] = ALL.filter(
        (name) =>
            !without.includes(name) &&
            // One branch or department leaves nothing to choose.
            !(
                ['branch', 'department'].includes(name) &&
                lists[name].options.length < 2
            ),
    ).map((name) => ({ name, ...lists[name] }));
    if (period)
        fields.push({
            name: 'from',
            label: t('academics.from'),
            options: [],
            date: true,
        });
    if (period || day)
        fields.push({
            name: 'to',
            label: t(period ? 'academics.to' : 'miqdar.onDay'),
            options: [],
            date: true,
        });

    return (
        <Filters
            url={url}
            values={{
                ...values,
                subject: String(
                    choices.subjects.find((item) =>
                        item.ids.includes(Number(values.subject)),
                    )?.id ?? values.subject,
                ),
            }}
            fields={[...fields, ...more]}
            keep={keep}
            pairs
        />
    );
}

function named(items: { id: number; name: string }[]) {
    return items.map((item) => ({ value: item.id, label: item.name }));
}
