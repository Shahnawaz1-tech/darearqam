import { inputClass } from '@/components/exams/shared';
import { FIELD } from '@/components/madrasa/ui';
import type { Skin } from './form';

export const WEBSITE: Skin = {
    input: FIELD,
    hint: 'text-sage',
    error: 'text-red-700',
    star: 'text-red-700',
    file: 'block w-full min-w-0 rounded-lg border border-forest/15 bg-white p-2 text-sm file:me-3 file:min-h-9 file:rounded-md file:border-0 file:bg-forest/10 file:px-3 file:font-semibold file:text-forest',
};

export const OFFICE: Skin = {
    input: inputClass,
    hint: 'text-muted-foreground',
    error: 'text-destructive',
    star: 'text-destructive',
    file: 'block w-full min-w-0 rounded-lg border border-input bg-background p-1.5 text-sm file:me-3 file:min-h-8 file:rounded-md file:border-0 file:bg-muted file:px-3 file:font-semibold file:text-foreground',
};
