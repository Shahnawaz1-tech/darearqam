import { router } from '@inertiajs/react';
import { Check, Circle, CloudDownload, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { FormSection } from '@/components/academics/form';
import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { guessDeviceName, prepareDevice } from '@/lib/offline-device';
import type { OfflineProfile } from '@/lib/offline-device';
import { unlockOfflineProfile } from '@/lib/offline-store';
import type { OfflineProfileRow } from '@/lib/offline-store';

export type ClassToTake = { id: number; name: string; students: number };

const SHORTEST_PIN = 8;

/**
 * Saves a copy on this device. The first time it asks for classes, a PIN and a
 * name; later the PIN that is there already is enough.
 */
export function PrepareForm({
    classes,
    profile,
    mostClasses,
    row,
    before,
    onDone,
    onCancel,
}: {
    classes: ClassToTake[];
    profile: OfflineProfile;
    mostClasses: number;
    /** The copy that is on this device now. */
    row: OfflineProfileRow | null;
    /** What the server knows about this device. */
    before: { name: string | null; classIds: number[] } | null;
    onDone: () => void;
    onCancel?: () => void;
}) {
    const { t, n } = useI18n();
    const [chosen, setChosen] = useState(() => {
        const known = before?.classIds.filter((id) =>
            classes.some((item) => item.id === id),
        );
        // One class needs no choosing.
        if (!known?.length) return classes.length === 1 ? [classes[0].id] : [];

        return known;
    });
    const [words, setWords] = useState('');
    const [pin, setPin] = useState('');
    const [again, setAgain] = useState('');
    const [name, setName] = useState(
        () => before?.name ?? guessDeviceName(navigator.userAgent),
    );
    const [isNewPin, setIsNewPin] = useState(row === null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<{
        classes?: string;
        pin?: string;
        form?: string;
    }>({});

    const hasClasses = classes.length > 0;
    const word = words.trim().toLocaleLowerCase();
    const shown = classes.filter((item) =>
        item.name.toLocaleLowerCase().includes(word),
    );
    const isLong = pin.trim().length >= SHORTEST_PIN;
    const isSame = pin !== '' && pin === again;
    const students = classes
        .filter((item) => chosen.includes(item.id))
        .reduce((sum, item) => sum + item.students, 0);
    let step = 0;

    async function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (saving) return;
        const wrong = {
            classes: !hasClasses
                ? undefined
                : chosen.length === 0
                  ? t('offline.chooseOne')
                  : chosen.length > mostClasses
                    ? t('offline.tooMany', { count: n(mostClasses) })
                    : undefined,
            pin:
                isNewPin && !(isLong && isSame)
                    ? t('offline.pinMismatch')
                    : undefined,
        };
        setErrors(wrong);
        if (wrong.classes || wrong.pin) {
            // The first thing to put right comes into view.
            event.currentTarget
                .querySelector<HTMLElement>(
                    wrong.classes
                        ? 'input[type=checkbox]'
                        : 'input[name=offline-pin]',
                )
                ?.focus();

            return;
        }
        setSaving(true);
        try {
            if (!isNewPin && row) {
                const isRight = await unlockOfflineProfile(row, pin).then(
                    () => true,
                    () => false,
                );
                if (!isRight) {
                    setErrors({ pin: t('offline.unlockError') });

                    return;
                }
            }
            await prepareDevice(profile, { classIds: chosen, name, pin });
            toast.success(t('offline.ready'));
            router.reload({ only: ['existingDevices'] });
            onDone();
        } catch (caught) {
            setErrors({
                form:
                    caught instanceof Error
                        ? caught.message
                        : t('offline.prepareError'),
            });
        } finally {
            setSaving(false);
        }
    }

    return (
        <form
            aria-label={t(row ? 'offline.updateTitle' : 'offline.newTitle')}
            className="grid gap-4"
            noValidate
            onSubmit={(event) => void save(event)}
        >
            {hasClasses && (
                <FormSection
                    step={++step}
                    title={t('offline.stepClasses')}
                    hint={t('offline.stepClassesHint')}
                >
                    <div className="col-span-full grid min-w-0 gap-3">
                        <div className="flex flex-wrap items-center gap-2">
                            {classes.length > 8 && (
                                <label className="relative min-w-0 flex-1 basis-56">
                                    <span className="sr-only">
                                        {t('offline.searchClass')}
                                    </span>
                                    <Search
                                        aria-hidden="true"
                                        className="pointer-events-none absolute inset-y-0 start-3 my-auto size-4 text-muted-foreground"
                                    />
                                    <input
                                        type="search"
                                        className={`${inputClass} bg-card ps-9`}
                                        placeholder={t('offline.searchClass')}
                                        value={words}
                                        onChange={(event) =>
                                            setWords(event.target.value)
                                        }
                                        onKeyDown={(event) =>
                                            event.key === 'Enter' &&
                                            event.preventDefault()
                                        }
                                    />
                                </label>
                            )}
                            {classes.length > 1 && (
                                <>
                                    {classes.length <= mostClasses && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setChosen(
                                                    classes.map((item) => item.id),
                                                )
                                            }
                                        >
                                            {t('offline.allClasses')}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        disabled={chosen.length === 0}
                                        onClick={() => setChosen([])}
                                    >
                                        {t('offline.noneOfThem')}
                                    </Button>
                                </>
                            )}
                        </div>
                        {classes.length > mostClasses && (
                            <p className="text-sm text-muted-foreground">
                                {t('offline.tooMany', { count: n(mostClasses) })}
                            </p>
                        )}
                        <ul className="grid max-h-80 gap-2 overflow-y-auto p-0.5 sm:grid-cols-2">
                            {shown.map((item) => {
                                const isChosen = chosen.includes(item.id);

                                return (
                                    <li key={item.id} className="min-w-0">
                                        <label
                                            className={`flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm transition-colors has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${isChosen ? 'border-brand-ink bg-iris-soft' : 'border-border hover:bg-subtle'}`}
                                        >
                                            <input
                                                type="checkbox"
                                                className="size-5 shrink-0 accent-brand"
                                                aria-invalid={Boolean(
                                                    errors.classes,
                                                )}
                                                checked={isChosen}
                                                disabled={
                                                    !isChosen &&
                                                    chosen.length >= mostClasses
                                                }
                                                onChange={() =>
                                                    setChosen(
                                                        isChosen
                                                            ? chosen.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      item.id,
                                                              )
                                                            : [
                                                                  ...chosen,
                                                                  item.id,
                                                              ],
                                                    )
                                                }
                                            />
                                            <span className="min-w-0">
                                                <bdi className="block font-medium break-words">
                                                    {item.name}
                                                </bdi>
                                                <span className="block text-xs text-muted-foreground">
                                                    {t(
                                                        'offline.classStudents',
                                                        {
                                                            count: n(
                                                                item.students,
                                                            ),
                                                        },
                                                    )}
                                                </span>
                                            </span>
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                        {shown.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                {t('classwork.noMatches')}
                            </p>
                        )}
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {t('offline.chosenClasses', {
                                classes: n(chosen.length),
                                students: n(students),
                            })}
                        </p>
                        {errors.classes && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.classes}
                            </p>
                        )}
                    </div>
                </FormSection>
            )}
            <FormSection
                step={++step}
                title={t(isNewPin ? 'offline.stepPin' : 'offline.stepOwnPin')}
                hint={t(
                    isNewPin ? 'offline.stepPinHint' : 'offline.stepOwnPinHint',
                )}
            >
                <Field
                    label={t('offline.pin')}
                    error={isNewPin ? undefined : errors.pin}
                    needed
                >
                    <PasswordInput
                        name="offline-pin"
                        autoComplete={
                            isNewPin ? 'new-password' : 'current-password'
                        }
                        className="h-11"
                        dir="ltr"
                        maxLength={64}
                        required
                        aria-invalid={Boolean(errors.pin)}
                        value={pin}
                        onChange={(event) => setPin(event.target.value)}
                    />
                </Field>
                {isNewPin && (
                    <Field label={t('offline.confirmPin')} needed>
                        <PasswordInput
                            name="offline-pin-again"
                            autoComplete="new-password"
                            className="h-11"
                            dir="ltr"
                            maxLength={64}
                            required
                            aria-invalid={Boolean(errors.pin)}
                            value={again}
                            onChange={(event) => setAgain(event.target.value)}
                        />
                    </Field>
                )}
                {isNewPin && (
                    <div className="col-span-full grid gap-1.5 text-sm">
                        <Rule met={isLong}>
                            {t('offline.pinLength', { count: n(SHORTEST_PIN) })}
                        </Rule>
                        <Rule met={isSame}>{t('offline.pinSame')}</Rule>
                        {errors.pin && (
                            <p role="alert" className="text-destructive">
                                {errors.pin}
                            </p>
                        )}
                    </div>
                )}
                {row && (
                    <Button
                        type="button"
                        variant="link"
                        className="col-span-full h-auto w-fit p-0 text-brand-ink underline"
                        onClick={() => {
                            setIsNewPin(!isNewPin);
                            setPin('');
                            setAgain('');
                            setErrors({});
                        }}
                    >
                        {t(isNewPin ? 'offline.keepPin' : 'offline.newPin')}
                    </Button>
                )}
            </FormSection>
            {!before?.name && (
                <FormSection
                    step={++step}
                    title={t('offline.stepName')}
                    hint={t('offline.stepNameHint')}
                >
                    <Field
                        label={t('offline.deviceName')}
                        className="col-span-full sm:max-w-sm"
                    >
                        <input
                            className={`${inputClass} h-11 bg-card`}
                            dir="auto"
                            maxLength={60}
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                        />
                    </Field>
                </FormSection>
            )}
            {errors.form && (
                <p
                    role="alert"
                    className="rounded-xl border border-danger-border bg-danger-soft p-3 text-sm text-danger-ink"
                >
                    {errors.form}
                </p>
            )}
            <div className="flex flex-wrap justify-end gap-2 max-sm:[&>button]:flex-1">
                {onCancel && (
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11"
                        disabled={saving}
                        onClick={onCancel}
                    >
                        {t('classwork.cancel')}
                    </Button>
                )}
                <Button type="submit" className="h-11" disabled={saving}>
                    <CloudDownload
                        aria-hidden="true"
                        className={saving ? 'motion-safe:animate-pulse' : ''}
                    />
                    {t(
                        saving
                            ? 'offline.preparing'
                            : row
                              ? 'offline.update'
                              : 'offline.prepare',
                    )}
                </Button>
            </div>
        </form>
    );
}

function Rule({ met, children }: { met: boolean; children: string }) {
    const Icon = met ? Check : Circle;

    return (
        <p
            className={`flex items-center gap-2 ${met ? 'text-success-ink' : 'text-muted-foreground'}`}
        >
            <Icon aria-hidden="true" className="size-4 shrink-0" />
            {children}
        </p>
    );
}
