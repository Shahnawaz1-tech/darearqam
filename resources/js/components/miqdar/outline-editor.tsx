import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, MoreHorizontal, Plus } from 'lucide-react';
import { useState } from 'react';
import { Check, useQuestion } from '@/components/academics/form';
import { linkClass } from '@/components/academics/shared';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { MEASURES } from '@/components/miqdar/syllabus';
import { useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n } from '@/lib/i18n';

export type Node = {
    id: number;
    parent_id: number | null;
    number: string;
    depth: number;
    /** Nothing stands under it, so it is what lessons are taught from. */
    is_topic: boolean;
    is_active: boolean;
    /** Switched on, and so is everything above it. */
    in_use: boolean;
    title: string;
    description: string | null;
    objectives: string | null;
    measure: string;
    unit_label: string | null;
    quantity: number;
    first_unit: number;
    planned_from: string | null;
    planned_to: string | null;
    periods: number | null;
    prerequisite_id: number | null;
    is_taught: boolean;
};
type Open =
    | { type: 'item'; node: Node | null; parent: Node | null }
    | { type: 'many'; parent: Node | null }
    | null;

/** The units and topics of a version. A published one only moves its targets. */
export function OutlineEditor({
    outline,
    versionId,
    isDraft,
    canChange,
    maxDepth,
    base,
}: {
    outline: Node[];
    versionId: number;
    isDraft: boolean;
    canChange: boolean;
    maxDepth: number;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const { ask, dialog } = useQuestion();
    const { processing, options } = useSave();
    const [open, setOpen] = useState<Open>(null);
    const editable = canChange && isDraft;
    const move = (node: Node, direction: 'up' | 'down') =>
        !processing &&
        router.post(`${base}/items/${node.id}/move`, { direction }, options());
    const beside = (node: Node) =>
        outline.filter((item) => item.parent_id === node.parent_id);

    return (
        <div className="grid gap-3">
            {editable && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        onClick={() =>
                            setOpen({ type: 'item', node: null, parent: null })
                        }
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        {t('miqdar.addTopic')}
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setOpen({ type: 'many', parent: null })}
                    >
                        {t('miqdar.addMany')}
                    </Button>
                </div>
            )}
            {outline.length === 0 ? (
                <p className="py-6 text-center text-sm text-muted-foreground">
                    {t('miqdar.emptyOutline')}
                </p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {outline.map((node) => {
                        const row = beside(node);
                        const at = row.indexOf(node);

                        return (
                            <li
                                key={node.id}
                                className={`flex items-start justify-between gap-2 py-2 ${node.in_use ? '' : 'opacity-60'}`}
                                style={{
                                    paddingInlineStart: `${node.depth * 1.25}rem`,
                                }}
                            >
                                <div className="min-w-0 py-1">
                                    <p
                                        className={`break-words ${node.is_topic ? '' : 'font-semibold'}`}
                                    >
                                        <bdi>
                                            <span className="text-muted-foreground tabular-nums">
                                                {node.number}
                                            </span>{' '}
                                            {node.title}
                                        </bdi>{' '}
                                        {!node.is_active && (
                                            <Pill tone="quiet">
                                                {t('miqdar.outOfUse')}
                                            </Pill>
                                        )}
                                    </p>
                                    <p className="text-xs text-muted-foreground empty:hidden">
                                        {[
                                            // A topic of one lesson needs no count.
                                            node.is_topic &&
                                                node.quantity > 1 &&
                                                words.amount(
                                                    node.quantity,
                                                    node.measure,
                                                    node.unit_label,
                                                ),
                                            node.is_topic &&
                                                node.quantity > 1 &&
                                                node.first_unit > 1 &&
                                                t('miqdar.topicRange', {
                                                    from: n(node.first_unit),
                                                    to: n(
                                                        node.first_unit +
                                                            node.quantity -
                                                            1,
                                                    ),
                                                }),
                                            node.periods !== null &&
                                                t('miqdar.periodCount', {
                                                    count: n(node.periods),
                                                }),
                                            node.planned_from &&
                                                node.planned_to &&
                                                t('academics.fromUntil', {
                                                    from: formatDate(
                                                        node.planned_from,
                                                        locale,
                                                    ),
                                                    until: formatDate(
                                                        node.planned_to,
                                                        locale,
                                                    ),
                                                }),
                                            node.is_taught &&
                                                t('miqdar.alreadyTaught'),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                                {canChange && (
                                    <div className="flex shrink-0">
                                        {editable && row.length > 1 && (
                                            <>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    disabled={
                                                        processing || at === 0
                                                    }
                                                    aria-label={t(
                                                        'miqdar.moveUp',
                                                        { topic: node.title },
                                                    )}
                                                    onClick={() =>
                                                        move(node, 'up')
                                                    }
                                                >
                                                    <ArrowUp
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    disabled={
                                                        processing ||
                                                        at === row.length - 1
                                                    }
                                                    aria-label={t(
                                                        'miqdar.moveDown',
                                                        { topic: node.title },
                                                    )}
                                                    onClick={() =>
                                                        move(node, 'down')
                                                    }
                                                >
                                                    <ArrowDown
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            </>
                                        )}
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t(
                                                        'miqdar.topicActions',
                                                        { topic: node.title },
                                                    )}
                                                >
                                                    <MoreHorizontal
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        setOpen({
                                                            type: 'item',
                                                            node,
                                                            parent: null,
                                                        })
                                                    }
                                                >
                                                    {t(
                                                        isDraft
                                                            ? 'miqdar.edit'
                                                            : 'miqdar.changeTargets',
                                                    )}
                                                </DropdownMenuItem>
                                                {editable &&
                                                    node.depth + 1 <
                                                        maxDepth && (
                                                        <>
                                                            <DropdownMenuItem
                                                                onSelect={() =>
                                                                    setOpen({
                                                                        type: 'item',
                                                                        node: null,
                                                                        parent: node,
                                                                    })
                                                                }
                                                            >
                                                                {t(
                                                                    'miqdar.addBelow',
                                                                )}
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                onSelect={() =>
                                                                    setOpen({
                                                                        type: 'many',
                                                                        parent: node,
                                                                    })
                                                                }
                                                            >
                                                                {t(
                                                                    'miqdar.addManyBelow',
                                                                )}
                                                            </DropdownMenuItem>
                                                        </>
                                                    )}
                                                {editable && (
                                                    <DropdownMenuItem
                                                        onSelect={() =>
                                                            router.post(
                                                                `${base}/items/${node.id}/toggle`,
                                                                {},
                                                                options(),
                                                            )
                                                        }
                                                    >
                                                        {t(
                                                            node.is_active
                                                                ? 'miqdar.takeOut'
                                                                : 'miqdar.putBack',
                                                        )}
                                                    </DropdownMenuItem>
                                                )}
                                                {editable && (
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onSelect={() =>
                                                            ask({
                                                                title: t(
                                                                    'miqdar.deleteTopic',
                                                                ),
                                                                text: t(
                                                                    node.is_topic
                                                                        ? 'miqdar.deleteTopicText'
                                                                        : 'miqdar.deleteUnitText',
                                                                    {
                                                                        topic: node.title,
                                                                    },
                                                                ),
                                                                action: t(
                                                                    'miqdar.delete',
                                                                ),
                                                                url: `${base}/items/${node.id}`,
                                                                method: 'delete',
                                                                destructive: true,
                                                            })
                                                        }
                                                    >
                                                        {t('miqdar.delete')}
                                                    </DropdownMenuItem>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {open?.type === 'item' && (
                <ItemDialog
                    node={open.node}
                    parent={open.parent}
                    outline={outline}
                    versionId={versionId}
                    isDraft={isDraft}
                    maxDepth={maxDepth}
                    base={base}
                    onClose={() => setOpen(null)}
                />
            )}
            {open?.type === 'many' && (
                <ManyDialog
                    parent={open.parent}
                    outline={outline}
                    versionId={versionId}
                    base={base}
                    onClose={() => setOpen(null)}
                />
            )}
            {dialog}
        </div>
    );
}

/** What a topic is measured in: pages, ayat, lessons or a word of their own. */
function MeasureFields({
    form,
    set,
    errors,
    quantityLabel,
}: {
    form: { measure: string; unit_label: string; quantity: string };
    set: (change: Partial<typeof form>) => void;
    errors: Record<string, string>;
    quantityLabel: string;
}) {
    const { t } = useI18n();
    const words = useWords();

    return (
        <>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('miqdar.measuredIn')} error={errors.measure}>
                    <select
                        className={inputClass}
                        value={form.measure}
                        onChange={(event) =>
                            set({ measure: event.target.value })
                        }
                    >
                        {MEASURES.map((measure) => (
                            <option key={measure} value={measure}>
                                {words.unit(measure, null)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={quantityLabel} error={errors.quantity}>
                    <input
                        type="number"
                        inputMode="numeric"
                        dir="ltr"
                        required
                        min={1}
                        className={`${inputClass} text-start`}
                        value={form.quantity}
                        onChange={(event) =>
                            set({ quantity: event.target.value })
                        }
                    />
                </Field>
            </div>
            {form.measure === 'custom' && (
                <Field
                    label={t('miqdar.ownUnit')}
                    hint={t('miqdar.ownUnitHint')}
                    error={errors.unit_label}
                >
                    <input
                        className={inputClass}
                        required
                        maxLength={40}
                        dir="auto"
                        value={form.unit_label}
                        onChange={(event) =>
                            set({ unit_label: event.target.value })
                        }
                    />
                </Field>
            )}
        </>
    );
}

function ItemDialog({
    node,
    parent,
    outline,
    versionId,
    isDraft,
    maxDepth,
    base,
    onClose,
}: {
    node: Node | null;
    parent: Node | null;
    outline: Node[];
    versionId: number;
    isDraft: boolean;
    maxDepth: number;
    base: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    // The next topic is most often like the one before it.
    const like =
        node ??
        [...outline]
            .reverse()
            .find((item) => item.is_topic && item.parent_id === parent?.id) ??
        parent ??
        [...outline].reverse().find((item) => item.is_topic);
    const [more, setMore] = useState(!isDraft);
    const [form, setForm] = useState({
        title: node?.title ?? '',
        parent_id: String(node?.parent_id ?? parent?.id ?? ''),
        measure: like?.measure ?? 'lesson',
        unit_label: like?.unit_label ?? '',
        quantity: String(node?.quantity ?? 1),
        first_unit: String(node?.first_unit ?? 1),
        planned_from: node?.planned_from ?? '',
        planned_to: node?.planned_to ?? '',
        periods: String(node?.periods ?? ''),
        prerequisite_id: String(node?.prerequisite_id ?? ''),
        description: node?.description ?? '',
        objectives: node?.objectives ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const isUnit = node !== null && !node.is_topic;
    /** The topic itself and everything under it cannot hold it. */
    const below = new Set<number>(node ? [node.id] : []);
    outline.forEach(
        (item) =>
            item.parent_id !== null &&
            below.has(item.parent_id) &&
            below.add(item.id),
    );
    const parents = outline.filter(
        (item) => item.depth + 1 < maxDepth && !below.has(item.id),
    );
    const title = t(
        !isDraft
            ? 'miqdar.changeTargets'
            : node
              ? 'miqdar.editTopic'
              : 'miqdar.addTopic',
    );

    return (
        <FormDialog
            title={title}
            text={
                isDraft
                    ? parent
                        ? t('miqdar.addBelowHint', { topic: parent.title })
                        : undefined
                    : t('miqdar.targetsHint', { topic: node?.title ?? '' })
            }
            onClose={onClose}
            onSubmit={() =>
                node
                    ? router.patch(
                          `${base}/items/${node.id}`,
                          form,
                          options(onClose),
                      )
                    : router.post(
                          `${base}/versions/${versionId}/items`,
                          form,
                          options(onClose),
                      )
            }
        >
            {isDraft && (
                <>
                    <Field label={t('miqdar.titleLabel')} error={errors.title}>
                        <input
                            className={inputClass}
                            required
                            maxLength={200}
                            dir="auto"
                            value={form.title}
                            onChange={(event) =>
                                set({ title: event.target.value })
                            }
                        />
                    </Field>
                    {isUnit ? (
                        <p className="text-sm text-muted-foreground">
                            {t('miqdar.unitHint')}
                        </p>
                    ) : (
                        <MeasureFields
                            form={form}
                            set={set}
                            errors={errors}
                            quantityLabel={t('miqdar.quantity')}
                        />
                    )}
                    {!isUnit && Number(form.quantity) > 1 && (
                        <Field
                            label={t('miqdar.firstUnit')}
                            hint={t('miqdar.firstUnitHint')}
                            error={errors.first_unit}
                        >
                            <input
                                type="number"
                                inputMode="numeric"
                                dir="ltr"
                                min={1}
                                className={`${inputClass} text-start`}
                                value={form.first_unit}
                                onChange={(event) =>
                                    set({ first_unit: event.target.value })
                                }
                            />
                        </Field>
                    )}
                </>
            )}
            {more ? (
                <>
                    {isDraft && (
                        <>
                            <Field
                                label={t('miqdar.partOf')}
                                error={errors.parent_id}
                            >
                                <select
                                    className={inputClass}
                                    value={form.parent_id}
                                    onChange={(event) =>
                                        set({ parent_id: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('miqdar.topLevel')}
                                    </option>
                                    {parents.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.number} {item.title}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {!isUnit && (
                                <Field
                                    label={t('miqdar.prerequisite')}
                                    hint={t('miqdar.prerequisiteHint')}
                                    error={errors.prerequisite_id}
                                >
                                    <select
                                        className={inputClass}
                                        value={form.prerequisite_id}
                                        onChange={(event) =>
                                            set({
                                                prerequisite_id:
                                                    event.target.value,
                                            })
                                        }
                                    >
                                        <option value="">
                                            {t('miqdar.noPrerequisite')}
                                        </option>
                                        {outline
                                            .filter(
                                                (item) =>
                                                    item.is_topic &&
                                                    item.id !== node?.id,
                                            )
                                            .map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.number} {item.title}
                                                </option>
                                            ))}
                                    </select>
                                </Field>
                            )}
                        </>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field
                            label={t('miqdar.plannedFrom')}
                            error={errors.planned_from}
                        >
                            <input
                                type="date"
                                className={inputClass}
                                value={form.planned_from}
                                onChange={(event) =>
                                    set({ planned_from: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('miqdar.plannedUntil')}
                            error={errors.planned_to}
                        >
                            <input
                                type="date"
                                className={inputClass}
                                min={form.planned_from || undefined}
                                value={form.planned_to}
                                onChange={(event) =>
                                    set({ planned_to: event.target.value })
                                }
                            />
                        </Field>
                    </div>
                    <Field
                        label={t('miqdar.neededPeriods')}
                        error={errors.periods}
                    >
                        <input
                            type="number"
                            inputMode="numeric"
                            dir="ltr"
                            min={1}
                            max={500}
                            className={`${inputClass} text-start`}
                            value={form.periods}
                            onChange={(event) =>
                                set({ periods: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('miqdar.description')}
                        error={errors.description}
                    >
                        <textarea
                            className={`${inputClass} h-16 py-2`}
                            maxLength={2000}
                            dir="auto"
                            value={form.description}
                            onChange={(event) =>
                                set({ description: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('miqdar.objectives')}
                        error={errors.objectives}
                    >
                        <textarea
                            className={`${inputClass} h-20 py-2`}
                            maxLength={2000}
                            dir="auto"
                            value={form.objectives}
                            onChange={(event) =>
                                set({ objectives: event.target.value })
                            }
                        />
                    </Field>
                </>
            ) : (
                <button
                    type="button"
                    className={`w-fit text-sm ${linkClass}`}
                    onClick={() => setMore(true)}
                >
                    {t('miqdar.topicDetails')}
                </button>
            )}
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** "Para 1" to "Para 30" in one go. */
function ManyDialog({
    parent,
    outline,
    versionId,
    base,
    onClose,
}: {
    parent: Node | null;
    outline: Node[];
    versionId: number;
    base: string;
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const like = parent ?? [...outline].reverse().find((item) => item.is_topic);
    const [form, setForm] = useState({
        title: '',
        first_number: '1',
        count: '10',
        measure: like?.measure ?? 'lesson',
        unit_label: like?.unit_label ?? '',
        quantity: '1',
        first_unit: '1',
        running: false,
        periods: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const number = (
        name: 'first_number' | 'count' | 'first_unit' | 'periods',
        max: number,
        required = true,
    ) => (
        <input
            type="number"
            inputMode="numeric"
            dir="ltr"
            required={required}
            min={1}
            max={max}
            className={`${inputClass} text-start`}
            value={form[name]}
            onChange={(event) => set({ [name]: event.target.value })}
        />
    );
    const last = Number(form.first_number) + Number(form.count) - 1;

    return (
        <FormDialog
            title={t('miqdar.addMany')}
            text={
                parent
                    ? t('miqdar.addBelowHint', { topic: parent.title })
                    : t('miqdar.addManyHint')
            }
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    `${base}/versions/${versionId}/items/many`,
                    { ...form, parent_id: parent?.id ?? '' },
                    options(onClose),
                )
            }
        >
            <Field
                label={t('miqdar.manyTitle')}
                hint={
                    form.title.trim() !== '' && last > 0
                        ? t('miqdar.manyPreview', {
                              first: `${form.title.trim()} ${n(Number(form.first_number))}`,
                              last: `${form.title.trim()} ${n(last)}`,
                          })
                        : t('miqdar.manyTitleHint')
                }
                error={errors.title}
            >
                <input
                    className={inputClass}
                    required
                    maxLength={150}
                    dir="auto"
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid grid-cols-2 gap-3">
                <Field label={t('miqdar.howMany')} error={errors.count}>
                    {number('count', 200)}
                </Field>
                <Field
                    label={t('miqdar.firstNumber')}
                    error={errors.first_number}
                >
                    {number('first_number', 10000)}
                </Field>
            </div>
            <MeasureFields
                form={form}
                set={set}
                errors={errors}
                quantityLabel={t('miqdar.quantityEach')}
            />
            {Number(form.quantity) > 1 && (
                <>
                    <Check
                        label={t('miqdar.running')}
                        hint={t('miqdar.runningHint')}
                        checked={form.running}
                        onChange={(running) => set({ running })}
                        error={errors.running}
                    />
                    {form.running && (
                        <Field
                            label={t('miqdar.firstUnit')}
                            error={errors.first_unit}
                        >
                            {number('first_unit', 100000)}
                        </Field>
                    )}
                </>
            )}
            <Field label={t('miqdar.periodsEach')} error={errors.periods}>
                {number('periods', 500, false)}
            </Field>
            <FormButtons
                label={t('miqdar.add')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
