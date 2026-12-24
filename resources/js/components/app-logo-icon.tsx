import type { ImgHTMLAttributes } from 'react';
import { useI18n } from '@/lib/i18n';

export default function AppLogoIcon(props: ImgHTMLAttributes<HTMLImageElement>) {
    const { t } = useI18n();
    return <img src="/madrasa-logo.png" alt={t('appLogoIcon.madrasaDarEArqamGurguri')} {...props} />;
}
