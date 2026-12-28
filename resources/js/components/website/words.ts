import { useI18n, type TranslationKey } from '@/lib/i18n';

/** Stored codes for sections, icons, figures and categories, and how to say them. */
const CODES: Record<string, TranslationKey> = {
    hero: 'words.sectionHero',
    services: 'words.sectionServices',
    about: 'words.sectionAbout',
    stats: 'words.sectionStats',
    departments: 'words.sectionDepartments',
    news: 'words.sectionNews',
    questions: 'words.sectionQuestions',
    articles: 'words.sectionArticles',
    library: 'words.sectionLibrary',
    prayer: 'words.sectionPrayer',
    gallery: 'words.sectionGallery',
    results: 'words.sectionResults',
    achievers: 'words.sectionAchievers',
    app: 'words.sectionApp',
    contact: 'words.sectionContact',
    mosque: 'words.iconMosque',
    book: 'words.iconBook',
    graduation: 'words.iconGraduation',
    form: 'words.iconForm',
    phone: 'words.iconPhone',
    users: 'words.iconUsers',
    star: 'words.iconStar',
    manual: 'words.sourceManual',
    students: 'words.sourceStudents',
    teachers: 'words.sourceTeachers',
    classes: 'words.sourceClasses',
    branches: 'words.sourceBranches',
    years: 'words.sourceYears',
    internal: 'madrasa.internalExam',
    wifaq: 'madrasa.wifaqExam',
    general: 'madrasa.category.general',
    admission: 'madrasa.category.admission',
    event: 'madrasa.category.event',
    urgent: 'madrasa.category.urgent',
    exam: 'madrasa.category.exam',
    holiday: 'madrasa.category.holiday',
    fee: 'madrasa.category.fee',
    quran: 'madrasa.category.quran',
    hadith: 'madrasa.category.hadith',
    fiqh: 'madrasa.category.fiqh',
    education: 'madrasa.category.education',
    character: 'madrasa.category.character',
    history: 'madrasa.category.history',
    research: 'madrasa.category.research',
    campus: 'madrasa.category.campus',
    events: 'madrasa.category.events',
    convocation: 'madrasa.category.convocation',
    programs: 'madrasa.category.programs',
    facebook: 'madrasa.social.facebook',
    youtube: 'madrasa.social.youtube',
    twitter: 'madrasa.social.twitter',
    instagram: 'madrasa.social.instagram',
    tiktok: 'madrasa.social.tiktok',
};

export function useCodeName() {
    const { t } = useI18n();

    return (code: string) => (CODES[code] ? t(CODES[code]) : code);
}

/** The pages every madrasa website has, to pick a link from. */
export const PAGES: [string, TranslationKey][] = [
    ['/madrasa', 'websiteEditor.pageHome'],
    ['/madrasa/page/about', 'madrasa.page.about'],
    ['/madrasa/departments', 'madrasa.section.departments'],
    ['/madrasa/page/admissions', 'madrasa.page.admissions'],
    ['/madrasa/apply', 'apply.title'],
    ['/madrasa/apply/status', 'apply.check'],
    ['/madrasa/page/academics', 'madrasa.page.academics'],
    ['/madrasa#results', 'madrasa.results'],
    ['/madrasa/news', 'madrasa.section.news'],
    ['/madrasa/articles', 'madrasa.section.articles'],
    ['/madrasa/library', 'madrasa.section.library'],
    ['/madrasa/gallery', 'madrasa.section.gallery'],
    ['/madrasa/questions', 'madrasa.section.questions'],
    ['/madrasa/page/contact', 'madrasa.page.contact'],
];

/** The section of the home page that each kind of content fills. */
export const SECTION_OF: Record<string, string> = {
    slide: 'hero',
    service: 'services',
    stat: 'stats',
    department: 'departments',
    news: 'news',
    question: 'questions',
    article: 'articles',
    book: 'library',
    gallery: 'gallery',
    holder: 'achievers',
};
