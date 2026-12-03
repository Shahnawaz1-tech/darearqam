import {
    createContext,
    useContext,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import AppLayout from '@/layouts/app-layout';
import { COPY, type StudentCopy } from '@/components/student/copy';
import { useAppLocale } from '@/hooks/use-app-locale';

type Lang = 'ur' | 'en';
type ShellContextValue = {
    lang: Lang;
    t: StudentCopy;
    search: string;
    setSearch: (value: string) => void;
    setLang: (value: Lang) => void;
};
const StudentShellContext = createContext<ShellContextValue | null>(null);

export function useStudentShell(): ShellContextValue {
    const value = useContext(StudentShellContext);
    if (!value)
        throw new Error('useStudentShell must be used inside StudentLayout.');
    return value;
}

export default function StudentLayout({ children }: { children: ReactNode }) {
    const { locale } = useAppLocale();
    const lang: Lang = locale === 'ar' ? 'ur' : locale;
    const [search, setSearch] = useState('');

    const context = useMemo(
        () => ({
            lang,
            t: COPY[lang],
            search,
            setSearch,
            setLang: (value: Lang) => {
                fetch('/locale', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    },
                    body: JSON.stringify({ locale: value }),
                }).finally(() => window.location.reload());
            },
        }),
        [lang, search],
    );

    return (
        <StudentShellContext.Provider value={context}>
            <AppLayout>
                <div
                    className="min-h-[calc(100svh-64px)] bg-[var(--page)] text-slate-800"
                    lang={lang}
                    dir={lang === 'en' ? 'ltr' : 'rtl'}
                    style={{
                        fontFamily:
                            lang !== 'en'
                                ? "'Noto Nastaliq Urdu', serif"
                                : "'Inter', system-ui, sans-serif",
                        lineHeight: lang === 'ur' ? 2.1 : 1.55,
                    }}
                >
                    {children}
                </div>
            </AppLayout>
        </StudentShellContext.Provider>
    );
}
