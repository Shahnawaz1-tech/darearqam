import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import arabic from './locales/ar.json';
import english from './locales/en.json';
import urdu from './locales/ur.json';

type DictionaryValue = string | { [key: string]: DictionaryValue };

function flattenDictionary(
    dictionary: Record<string, DictionaryValue>,
    prefix = '',
): Record<string, string> {
    return Object.entries(dictionary).reduce<Record<string, string>>(
        (translations, [key, value]) => {
            const fullKey = prefix ? `${prefix}.${key}` : key;

            if (typeof value === 'string') {
                translations[fullKey] = value;
            } else {
                Object.assign(translations, flattenDictionary(value, fullKey));
            }

            return translations;
        },
        {},
    );
}

void i18n.use(initReactI18next).init({
    resources: {
        en: { translation: flattenDictionary(english) },
        ur: { translation: flattenDictionary(urdu) },
        ar: { translation: flattenDictionary(arabic) },
    },
    lng: 'en',
    fallbackLng: 'en',
    keySeparator: false,
    // The locale files use single-brace placeholders ("{n} records"), not
    // i18next's default "{{n}}", so match that or values render literally.
    interpolation: { escapeValue: false, prefix: '{', suffix: '}' },
    returnEmptyString: false,
});

export default i18n;
