import {
    createContext,
    useContext,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import AppLayout from '@/layouts/app-layout';
import { COPY, type StudentCopy } from '@/components/student/copy';
import { useAppLocale, type AppLocale } from '@/hooks/use-app-locale';

type Lang = AppLocale;
type ShellContextValue = {
    lang: Lang;
    t: StudentCopy;
    search: string;
    setSearch: (value: string) => void;
};
const StudentShellContext = createContext<ShellContextValue | null>(null);

export function useStudentShell(): ShellContextValue {
    const value = useContext(StudentShellContext);
    if (!value)
        throw new Error('useStudentShell must be used inside StudentLayout.');
    return value;
}

export default function StudentLayout({ children }: { children: ReactNode }) {
    const { locale: lang } = useAppLocale();
    const [search, setSearch] = useState('');

    const context = useMemo(
        () => ({
            lang,
            t: COPY[lang === 'ur' ? 'ur' : 'en'],
            search,
            setSearch,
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
                            lang === 'ur'
                                ? "'Noto Nastaliq Urdu', serif"
                                : lang === 'ar'
                                  ? "'Noto Naskh Arabic', serif"
                                  : "'Instrument Sans', system-ui, sans-serif",
                        lineHeight: lang === 'en' ? 1.55 : 2.1,
                    }}
                >
                    {children}
                </div>
            </AppLayout>
        </StudentShellContext.Provider>
    );
}
