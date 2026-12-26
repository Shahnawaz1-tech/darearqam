import { Activity as ActivityIcon, MessageSquareText } from 'lucide-react';
import { RemarkList } from '@/components/classwork/remark-list';
import {
    Nothing,
    Section,
    Timeline,
} from '@/components/students/profile/shared';
import type { Activity } from '@/components/students/profile/types';
import { useI18n } from '@/lib/i18n';

export function ActivityTab({ activity }: { activity: Activity }) {
    const { t } = useI18n();

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            <Section
                title={t('studentProfile.history')}
                hint={t('studentProfile.historyHint')}
                icon={ActivityIcon}
            >
                {activity.items.length === 0 ? (
                    <Nothing
                        icon={ActivityIcon}
                        title={t('studentProfile.noActivityHistory')}
                    />
                ) : (
                    <Timeline items={activity.items} />
                )}
            </Section>
            <Section
                title={t('remarks.title')}
                hint={t('studentProfile.remarksHint')}
                icon={MessageSquareText}
            >
                <RemarkList remarks={activity.remarks} />
            </Section>
        </div>
    );
}
