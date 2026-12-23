import { Pencil, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export function RowActions({
    onEdit,
    onDelete,
}: {
    onEdit: () => void;
    onDelete: () => void;
}) {
    const { t } = useI18n();

    return (
        <span className="flex gap-1">
            <Button size="sm" variant="outline" onClick={onEdit}>
                <Pencil className="size-4" />
                {t('classwork.edit')}
            </Button>
            <Button size="sm" variant="outline" onClick={onDelete}>
                <Trash2 className="size-4" />
                {t('classwork.delete')}
            </Button>
        </span>
    );
}
