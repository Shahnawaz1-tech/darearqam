/** The languages a madrasa can write its website in, the first one shown first. */
export type Lang = 'ur' | 'en' | 'ar';
export type Words = Record<Lang, string | null>;
export type Errors = Record<string, string | undefined>;

export type FieldDefinition = {
    key: string;
    label: string;
    kind:
        | 'i18n'
        | 'i18n_long'
        | 'string'
        | 'long'
        | 'number'
        | 'url'
        | 'bool'
        | 'select'
        | 'datetime'
        | 'image'
        | 'file';
    required?: boolean;
    options?: string[];
    min?: number;
    max?: number;
};

export type ContentType = { label: string; fields: FieldDefinition[] };

export type Entry = Record<string, unknown> & {
    id: number;
    title: Partial<Words>;
    image_url?: string | null;
    has_file?: boolean;
    is_published: boolean;
    /** Published, but for a later day. */
    scheduled: boolean;
};

export type NavChild = { label: Words; url: string };
export type NavItem = NavChild & { children: NavChild[] };

export type SectionSetting = {
    key: string;
    enabled: boolean;
    /** Replace the usual heading, when written. */
    title?: Words | null;
    text?: Words | null;
};

export type Settings = {
    identity: { name: Words; tagline: Words; intro: Words };
    announcement: { enabled: boolean; text: Words; url: string | null };
    social: Record<string, string | null>;
    contact: {
        address: Words;
        hours: Words;
        phone: string | null;
        whatsapp: string | null;
        email: string | null;
        map_embed_url: string | null;
    };
    nav: NavItem[];
    sections: SectionSetting[];
    about: {
        intro: Words;
        history: Words;
        mission: Words;
        vision: Words;
        founder: Words;
        established: string | null;
        image_path: string | null;
        founder_image_path: string | null;
    };
    pages: Record<'admissions' | 'academics' | 'privacy' | 'terms', Words>;
    prayer: {
        latitude: number | string | null;
        longitude: number | string | null;
        timezone: string;
        city: Words;
        method: string;
        asr: string;
        hijri_offset: number | string;
    };
    app: {
        description: Words;
        play_url: string | null;
        store_url: string | null;
        image_path: string | null;
    };
    footer: { text: Words };
    seo: { title: Words; description: Words };
};

export type Counts = Record<string, { total: number; live: number }>;

export type SectionState = {
    key: string;
    state: 'shown' | 'off' | 'empty';
    /** The content that fills it, when it has entries of its own. */
    type: string | null;
    live: number | null;
};

export type Step = { key: string; done: boolean };

export type Office = {
    phone: string;
    whatsapp: string;
    email: string;
    address: string;
};
