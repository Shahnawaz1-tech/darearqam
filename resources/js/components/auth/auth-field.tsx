import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

type ControlProps = {
    id: string;
    name: string;
    'aria-invalid': boolean;
    'aria-describedby': string | undefined;
};

/**
 * Label, control and error message wired together for assistive technology.
 * The control receives the props; spread them onto the input.
 */
export function AuthField({
    id,
    name = id,
    label,
    error,
    action,
    children,
}: {
    id: string;
    name?: string;
    label: string;
    error?: string;
    /** Extra link on the label row, e.g. "Forgot password?". */
    action?: React.ReactNode;
    children: (field: ControlProps) => React.ReactNode;
}) {
    const errorId = `${id}-error`;

    return (
        <div className="grid content-start gap-1.5">
            <div className="flex flex-wrap items-center justify-between gap-x-3">
                <Label htmlFor={id}>{label}</Label>
                {action}
            </div>
            {children({
                id,
                name,
                'aria-invalid': !!error,
                'aria-describedby': error ? errorId : undefined,
            })}
            <InputError id={errorId} message={error} />
        </div>
    );
}
