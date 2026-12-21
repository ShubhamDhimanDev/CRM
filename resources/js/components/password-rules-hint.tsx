import type { HTMLAttributes } from 'react';
import { describePasswordRules } from '@/lib/password-rules';
import { cn } from '@/lib/utils';

/** What a new password needs, from the server's `passwordRules` prop. */
export default function PasswordRulesHint({
    rules,
    className,
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { rules: string }) {
    const description = describePasswordRules(rules);

    return description ? (
        <p
            {...props}
            className={cn('text-sm text-muted-foreground', className)}
        >
            {description}
        </p>
    ) : null;
}
