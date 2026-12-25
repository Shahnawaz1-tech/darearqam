import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** Used as a ref: brings an element into view when it first appears. */
export const reveal = (node: HTMLElement | null) => node?.scrollIntoView({ block: 'nearest' });

/** A name inside a sentence of another writing direction keeps the date or number beside it in place. */
export const isolate = (text: string) => `\u2068${text}\u2069`;
