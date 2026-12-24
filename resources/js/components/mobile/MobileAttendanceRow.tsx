import { MobileAvatar } from '@/components/mobile/MobileAvatar';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type MobileAttendanceValue = 'present' | 'absent' | null;

type Props = {
    name: string;
    roll?: string | null;
    photo?: string | null;
    value: MobileAttendanceValue;
    onChange: (value: 'present' | 'absent') => void;
    disabled?: boolean;
};

export function MobileAttendanceRow({ name, roll, photo, value, onChange, disabled }: Props) {
    const { t } = useI18n();
    const base =
        'flex size-11 items-center justify-center rounded-full text-sm font-bold transition-colors disabled:opacity-50';

    return (
        <div className="flex items-center gap-3 rounded-2xl bg-card p-3 shadow-sm">
            <MobileAvatar name={name} src={photo} />
            <div className="min-w-0 flex-1 text-sm">
                <p className="truncate font-bold">{name}</p>
                {roll && (
                    <p className="text-xs text-foreground-tertiary">
                        {t('mobile.roll')}: {roll}
                    </p>
                )}
            </div>
            <button
                type="button"
                disabled={disabled}
                aria-pressed={value === 'present'}
                aria-label={`${name}: ${t('mobile.present')}`}
                onClick={() => onChange('present')}
                className={cn(
                    base,
                    value === 'present'
                        ? 'bg-spring-green-500 text-white shadow'
                        : 'bg-subtle text-foreground-faint',
                )}
            >
                {t('attendance.page.letterPresent')}
            </button>
            <button
                type="button"
                disabled={disabled}
                aria-pressed={value === 'absent'}
                aria-label={`${name}: ${t('mobile.absent')}`}
                onClick={() => onChange('absent')}
                className={cn(
                    base,
                    value === 'absent'
                        ? 'bg-rose-500 text-white shadow'
                        : 'bg-subtle text-foreground-faint',
                )}
            >
                {t('attendance.page.letterAbsent')}
            </button>
        </div>
    );
}
