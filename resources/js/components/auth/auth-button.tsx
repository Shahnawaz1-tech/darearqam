import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** Full-width submit button that blocks repeat clicks while submitting. */
export function AuthButton({
    processing,
    busyLabel,
    children,
    disabled,
    ...props
}: React.ComponentProps<typeof Button> & {
    processing: boolean;
    busyLabel: string;
}) {
    return (
        <Button
            type="submit"
            disabled={processing || disabled}
            aria-busy={processing}
            className="h-11 w-full rounded-xl bg-brand font-semibold text-brand-foreground shadow-md hover:bg-brand-hover"
            {...props}
        >
            {processing && <Spinner />}
            {processing ? busyLabel : children}
        </Button>
    );
}
