import { Head, Link } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { cardClass } from '@/components/exams/shared';
import type { CardPerson, CardSchool } from '@/components/id-cards/card-text';
import { OwnCard } from '@/components/id-cards/own-card';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { edit as profile } from '@/routes/profile';

type Props = { card: CardPerson; school: CardSchool };

/** The card of the teacher or staff member who is signed in, and nobody else's. */
export default function StaffIdCard({ card, school }: Props) {
    const { t } = useI18n();

    return (
        <AdminPageContent className="max-w-6xl">
            <Head title={t('idCards.staffIdCard')} />
            <AdminPageHeader
                title={t('idCards.staffIdCard')}
                description={t('idCard.useThisQrCodeFor')}
            />
            <section className={cardClass}>
                <OwnCard
                    card={card}
                    school={school}
                    type="staff"
                    notes={[
                        card.photo
                            ? t('idCards.photoFromProfile')
                            : t('idCards.noPhotoInProfile'),
                    ]}
                    action={
                        <Button
                            asChild
                            variant="outline"
                            className="min-h-11 sm:min-h-10"
                        >
                            <Link href={profile()}>
                                <Camera aria-hidden />
                                {card.photo
                                    ? t('idCards.changePhoto')
                                    : t('idCards.addPhoto')}
                            </Link>
                        </Button>
                    }
                />
            </section>
        </AdminPageContent>
    );
}
