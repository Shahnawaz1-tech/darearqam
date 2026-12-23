import { router } from '@inertiajs/react';
import { useState } from 'react';
import { SelectField } from '@/components/classwork/class-fields';
import type { Option } from '@/components/classwork/shared';
import { useI18n } from '@/lib/i18n';

export type StudentChoice = Option & {
    number: string | null;
    hasParent: boolean;
};

/**
 * Pick a class, then one of its students. The page must have an optional
 * `students` prop that answers to `for_class`.
 */
export function StudentPicker({
    classes,
    students,
    value,
    error,
    needsParent = false,
    onChange,
}: {
    classes: Option[];
    students?: StudentChoice[];
    value: string;
    error?: string;
    /** Only students whose parent has an account can be picked. */
    needsParent?: boolean;
    onChange: (studentId: string) => void;
}) {
    const { t } = useI18n();
    const [classId, setClassId] = useState('');
    const [loading, setLoading] = useState(false);

    function pick(id: string) {
        setClassId(id);
        onChange('');
        if (id === '') return;
        router.reload({
            only: ['students'],
            data: { for_class: id },
            preserveUrl: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    const list = classId === '' || loading ? [] : (students ?? []);
    const usable = needsParent ? list.filter((item) => item.hasParent) : list;
    const hidden = list.length - usable.length;

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <SelectField
                label={t('classwork.class')}
                value={classId}
                options={classes}
                required
                onChange={pick}
            />
            <SelectField
                label={t('classwork.student')}
                value={value}
                options={usable.map((item) => ({
                    id: item.id,
                    name: item.number
                        ? `${item.name} (${item.number})`
                        : item.name,
                }))}
                empty={
                    loading
                        ? t('classwork.loading')
                        : classId !== '' && usable.length === 0
                          ? t('classwork.noStudents')
                          : undefined
                }
                required
                disabled={classId === '' || loading}
                error={error}
                hint={
                    hidden > 0
                        ? t('messages.withoutParent', { count: hidden })
                        : undefined
                }
                onChange={onChange}
            />
        </div>
    );
}
