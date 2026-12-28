import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type FormFieldProps = {
    id: string;
    label: string;
    /** Screen-reader context for repeated labels, such as "rate 2". */
    labelContext?: string;
    error?: string;
    description?: ReactNode;
    className?: string;
    children: ReactNode;
};

/**
 * A labelled admin form field with its help text and server error. Spread
 * `controlProps(id, error)` from `@/lib/form-errors` on the control.
 */
export function FormField({
    id,
    label,
    labelContext,
    error,
    description,
    className,
    children,
}: FormFieldProps) {
    return (
        <div className={cn('grid content-start gap-2', className)}>
            <Label htmlFor={id}>
                {label}
                {labelContext && (
                    <span className="sr-only"> ({labelContext})</span>
                )}
            </Label>
            {children}
            {description && (
                <p
                    id={`${id}-description`}
                    className="text-sm text-muted-foreground"
                >
                    {description}
                </p>
            )}
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
