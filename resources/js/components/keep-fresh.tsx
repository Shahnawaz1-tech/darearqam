import { useRefresh } from '@/hooks/use-refresh';

/**
 * Asks the server again every so many seconds, for as long as this is on the
 * page. For work that ends by itself: leave it out once the work is done.
 */
export function KeepFresh({
    seconds,
    only,
}: {
    seconds: number;
    only: string[];
}) {
    useRefresh(seconds * 1000, only);

    return null;
}
