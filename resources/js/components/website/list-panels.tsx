import { Link } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    CornerDownRight,
    Plus,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/admin/homepage';
import { LinkField, Switch, words, WordsField } from './fields';
import { Group, PanelForm, usePanel } from './panel';
import type {
    Errors,
    Lang,
    NavChild,
    NavItem,
    SectionSetting,
    SectionState,
    Settings,
} from './types';
import { useCodeName } from './words';

/** The part of the screen where a section without entries of its own is filled. */
const SETTINGS_OF: Record<string, string> = {
    about: 'about',
    prayer: 'prayer',
    app: 'more',
    contact: 'contact',
};

export function StatePill({ state }: { state: SectionState['state'] }) {
    const { t } = useI18n();

    return (
        <Pill
            tone={
                state === 'shown'
                    ? 'good'
                    : state === 'empty'
                      ? 'wait'
                      : 'quiet'
            }
        >
            {t(`websiteEditor.state.${state}`)}
        </Pill>
    );
}

/** Where the content of a section is changed. Null for one that fills itself. */
export function sectionLink(section: { key: string; type: string | null }) {
    const tab = section.type ?? SETTINGS_OF[section.key];

    return tab ? index.url({ query: { tab } }) : null;
}

function moved<T>(list: T[], from: number, by: number): T[] {
    const next = [...list];
    const [item] = next.splice(from, 1);
    next.splice(from + by, 0, item);

    return next;
}

function Arrows({
    name,
    place,
    count,
    onMove,
}: {
    name: string;
    place: number;
    count: number;
    onMove: (by: number) => void;
}) {
    const { t } = useI18n();

    return (
        <span className="flex shrink-0">
            <Button
                type="button"
                size="icon"
                variant="ghost"
                className="size-8"
                aria-label={`${t('rules.moveUp')}: ${name}`}
                disabled={place === 0}
                onClick={() => onMove(-1)}
            >
                <ArrowUp />
            </Button>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                className="size-8"
                aria-label={`${t('rules.moveDown')}: ${name}`}
                disabled={place === count - 1}
                onClick={() => onMove(1)}
            >
                <ArrowDown />
            </Button>
        </span>
    );
}

/** What the home page shows, in which order and under which heading. */
export function SectionsPanel({
    settings,
    sections: states,
}: {
    settings: Settings;
    sections: SectionState[];
}) {
    const { t } = useI18n();
    const codeName = useCodeName();
    const { data, errors, replace, lang, frame } = usePanel(
        settings,
        ['sections'],
        ({ sections }) => sections.flatMap(({ title, text }) => [title, text]),
    );
    const [open, setOpen] = useState<string | null>(null);
    const { sections } = data;
    const change = (key: string, next: Partial<SectionSetting>) =>
        replace(
            'sections',
            sections.map((section) =>
                section.key === key ? { ...section, ...next } : section,
            ),
        );

    return (
        <PanelForm
            title={t('websiteEditor.tab.sections')}
            hint={t('websiteEditor.sectionsHint')}
            frame={frame}
        >
            <ol className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card">
                {sections.map((section, i) => {
                    const { key, enabled } = section;
                    const name = codeName(key);
                    const stored = states.find((state) => state.key === key);
                    const link = stored && sectionLink(stored);
                    const refused = Object.keys(errors).some((error) =>
                        error.startsWith(`sections.${i}.`),
                    );
                    const expanded = open === key || refused;

                    return (
                        <li key={key}>
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-2 p-3 sm:px-4">
                                <Arrows
                                    name={name}
                                    place={i}
                                    count={sections.length}
                                    onMove={(by) =>
                                        replace(
                                            'sections',
                                            moved(sections, i, by),
                                        )
                                    }
                                />
                                <div className="min-w-0 flex-1 basis-40">
                                    <p
                                        className={`font-medium ${enabled ? '' : 'text-muted-foreground'}`}
                                    >
                                        {name}
                                    </p>
                                    <p className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        {!enabled ? (
                                            <StatePill state="off" />
                                        ) : (
                                            stored &&
                                            stored.state !== 'off' && (
                                                <StatePill
                                                    state={stored.state}
                                                />
                                            )
                                        )}
                                        {link && (
                                            <Link
                                                href={link}
                                                className="font-medium text-brand-ink underline underline-offset-4"
                                            >
                                                {t(
                                                    'websiteEditor.changeContent',
                                                )}
                                            </Link>
                                        )}
                                    </p>
                                </div>
                                <div className="ms-auto flex items-center gap-2">
                                    {key !== 'hero' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            aria-expanded={expanded}
                                            onClick={() =>
                                                setOpen(
                                                    open === key ? null : key,
                                                )
                                            }
                                        >
                                            {t('websiteEditor.heading')}
                                            <ChevronDown
                                                aria-hidden="true"
                                                className={
                                                    expanded ? 'rotate-180' : ''
                                                }
                                            />
                                        </Button>
                                    )}
                                    <Switch
                                        label={`${t('websiteEditor.show')}: ${name}`}
                                        checked={enabled}
                                        onChange={(value) =>
                                            change(key, { enabled: value })
                                        }
                                    />
                                </div>
                            </div>
                            {expanded && (
                                <div className="grid gap-4 border-t border-border bg-subtle/50 p-4 sm:grid-cols-2">
                                    <WordsField
                                        label={t('websiteEditor.headingTitle')}
                                        name={`sections.${i}.title`}
                                        lang={lang}
                                        value={section.title}
                                        onChange={(title) =>
                                            change(key, { title })
                                        }
                                        errors={errors}
                                        maxLength={80}
                                        hint={t('websiteEditor.headingHint')}
                                    />
                                    <WordsField
                                        label={t('websiteEditor.headingText')}
                                        name={`sections.${i}.text`}
                                        lang={lang}
                                        value={section.text}
                                        onChange={(text) =>
                                            change(key, { text })
                                        }
                                        errors={errors}
                                        maxLength={250}
                                    />
                                </div>
                            )}
                        </li>
                    );
                })}
            </ol>
            <p className="text-sm text-muted-foreground">
                {t('homepage.aSectionWithNoPublished')}
            </p>
        </PanelForm>
    );
}

function MenuRow({
    name,
    row,
    lang,
    errors,
    onChange,
}: {
    /** Its place in the form, as the server names it in a message. */
    name: string;
    row: NavChild;
    lang: Lang;
    errors: Errors;
    onChange: (next: Partial<NavChild>) => void;
}) {
    const { t } = useI18n();

    return (
        <>
            <WordsField
                label={t('websiteEditor.menuWords')}
                needed
                name={`${name}.label`}
                lang={lang}
                value={row.label}
                onChange={(label) => onChange({ label })}
                errors={errors}
                maxLength={60}
            />
            <LinkField
                label={t('websiteEditor.opens')}
                needed
                value={row.url}
                onChange={(url) => onChange({ url })}
                error={errors[`${name}.url`]}
            />
        </>
    );
}

const BLANK_ROW: NavChild = { label: words(), url: '' };

/** The menu at the top of every page, with the items that open below another. */
export function MenuPanel({
    settings,
    standard,
}: {
    settings: Settings;
    standard: NavItem[];
}) {
    const { t } = useI18n();
    const { data, errors, replace, lang, frame } = usePanel(
        settings,
        ['nav'],
        ({ nav }) => nav.map(({ label }) => label),
    );
    const { nav } = data;
    // Rows have no number of their own. When one moves or goes, all start anew.
    const [round, setRound] = useState(0);
    const setNav = (next: NavItem[]) => replace('nav', next);
    const rearrange = (next: NavItem[]) => {
        setNav(next);
        setRound((count) => count + 1);
    };
    const change = (place: number, next: Partial<NavItem>) =>
        setNav(
            nav.map((item, i) => (i === place ? { ...item, ...next } : item)),
        );

    return (
        <PanelForm
            title={t('websiteEditor.tab.menu')}
            hint={t('websiteEditor.menuHint')}
            frame={frame}
            actions={
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        if (window.confirm(t('websiteEditor.standardMenuAsk')))
                            rearrange(standard);
                    }}
                >
                    <RotateCcw aria-hidden="true" />
                    {t('websiteEditor.standardMenu')}
                </Button>
            }
        >
            {nav.map((item, i) => {
                const children = item.children ?? [];
                const name = words(item.label)[lang] || String(i + 1);

                return (
                    <Group key={`${round}-${i}`}>
                        <div className="-mb-2 flex items-center gap-1 sm:col-span-2">
                            <h3 className="min-w-0 flex-1 truncate font-semibold">
                                <bdi>
                                    {t('homepage.menuItemValue', {
                                        value: i + 1,
                                    })}
                                </bdi>
                            </h3>
                            <Arrows
                                name={name}
                                place={i}
                                count={nav.length}
                                onMove={(by) => rearrange(moved(nav, i, by))}
                            />
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                className="size-8"
                                aria-label={`${t('homepage.removeMenuItem')}: ${name}`}
                                onClick={() =>
                                    rearrange(nav.filter((_, k) => k !== i))
                                }
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        <MenuRow
                            name={`nav.${i}`}
                            row={item}
                            lang={lang}
                            errors={errors}
                            onChange={(next) => change(i, next)}
                        />
                        {children.map((child, c) => (
                            <div
                                key={c}
                                className="flex items-start gap-2 sm:col-span-2"
                            >
                                <CornerDownRight
                                    aria-hidden="true"
                                    className="mt-9 size-4 shrink-0 text-muted-foreground rtl:-scale-x-100"
                                />
                                <div className="grid min-w-0 flex-1 gap-4 sm:grid-cols-2">
                                    <MenuRow
                                        name={`nav.${i}.children.${c}`}
                                        row={child}
                                        lang={lang}
                                        errors={errors}
                                        onChange={(next) =>
                                            change(i, {
                                                children: children.map(
                                                    (other, k) =>
                                                        k === c
                                                            ? {
                                                                  ...other,
                                                                  ...next,
                                                              }
                                                            : other,
                                                ),
                                            })
                                        }
                                    />
                                </div>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="mt-7 size-8"
                                    aria-label={t(
                                        'homepage.removeDropdownItem',
                                    )}
                                    onClick={() =>
                                        rearrange(
                                            nav.map((other, k) =>
                                                k === i
                                                    ? {
                                                          ...other,
                                                          children:
                                                              children.filter(
                                                                  (_, x) =>
                                                                      x !== c,
                                                              ),
                                                      }
                                                    : other,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        ))}
                        {children.length < 12 && (
                            <div className="sm:col-span-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        change(i, {
                                            children: [...children, BLANK_ROW],
                                        })
                                    }
                                >
                                    <Plus aria-hidden="true" />
                                    {t('homepage.addDropdownItem')}
                                </Button>
                            </div>
                        )}
                    </Group>
                );
            })}
            {nav.length < 12 && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        setNav([...nav, { ...BLANK_ROW, children: [] }])
                    }
                >
                    <Plus aria-hidden="true" />
                    {t('homepage.addMenuItem')}
                </Button>
            )}
        </PanelForm>
    );
}
