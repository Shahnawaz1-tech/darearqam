import {
    createContext,
    useContext,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import AppLayout from '@/layouts/app-layout';
import { TEACHER_COPY, type TeacherCopy } from '@/components/teacher/copy';
import { useAppLocale, type AppLocale } from '@/hooks/use-app-locale';

type ShellContext = {
    lang: AppLocale;
    t: TeacherCopy;
    search: string;
    setSearch: (value: string) => void;
};
const TeacherShellContext = createContext<ShellContext | null>(null);

export function useTeacherShell(): ShellContext {
    const value = useContext(TeacherShellContext);
    if (!value)
        throw new Error('useTeacherShell must be used inside TeacherLayout.');
    return value;
}

export default function TeacherLayout({ children }: { children: ReactNode }) {
    const { locale: lang } = useAppLocale();
    const [search, setSearch] = useState('');

    const context = useMemo(
        () => ({
            lang,
            t: TEACHER_COPY[lang === 'ur' ? 'ur' : 'en'],
            search,
            setSearch,
        }),
        [lang, search],
    );

    return (
        <TeacherShellContext.Provider value={context}>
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
        </TeacherShellContext.Provider>
    );
}
