export interface Entry {
    id: number;
    slug: string;
    title: string;
    titles: { ur?: string; en?: string; ar?: string };
    summary: string;
    body?: string;
    category: string | null;
    image: string | null;
    url: string | null;
    featured: boolean;
    date: string | null;
    button_label: string;
    button2_label: string;
    button2_url: string | null;
    duration: string;
    icon: string | null;
    author: string | null;
    publication: string | null;
    approved_by: string | null;
    can_read: boolean;
    can_download: boolean;
}

export interface NavItem {
    label: string;
    url: string;
    children?: { label: string; url: string }[];
}

export interface Site {
    configured: boolean;
    /** Where this website's addresses start: "/madrasa" or "/m/name". */
    base: string;
    /** Seen by its owner before it is open to visitors. */
    preview: boolean;
    /** Families can apply for admission online. */
    apply: boolean;
    name: string;
    names: { ur?: string; en?: string; ar?: string };
    tagline: string;
    intro: string;
    /** What search engines show for the home page, when the madrasa wrote it. */
    metaTitle: string;
    metaDescription: string;
    logo: string;
    announcement: { text: string; url: string } | null;
    social: Record<string, string>;
    contact: {
        address: string;
        hours: string;
        phone: string;
        whatsapp: string;
        email: string;
        map: string;
    };
    nav: NavItem[];
    footerText: string;
    footerDepartments: Entry[];
    legal: ('privacy' | 'terms')[];
    hijriOffset: number;
    timezone: string;
}

export interface About {
    intro: string;
    mission: string;
    vision: string;
    founder: string;
    history: string;
    established: string;
    image: string | null;
    founderImage: string | null;
}

export interface Prayer {
    city: string;
    date: string;
    timezone: string;
    method: string;
    times: Record<string, string | null>;
}
