import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

const tints = [
    'bg-tint-1',
    'bg-tint-2',
    'bg-tint-3',
    'bg-tint-4',
    'bg-tint-5',
] as const;

/** The same name always gets the same tint. */
function tintOf(name: string): string {
    const sum = Array.from(name).reduce(
        (total, letter) => total + (letter.codePointAt(0) ?? 0),
        0,
    );

    return tints[sum % tints.length];
}

/**
 * A person as their initials on a soft tint, next to their name (so it is
 * hidden from screen readers).
 */
export function PersonAvatar({
    name,
    className,
}: {
    name: string;
    className?: string;
}) {
    const getInitials = useInitials();

    return (
        <span
            aria-hidden="true"
            className={cn(
                'flex size-12 shrink-0 items-center justify-center rounded-full font-display font-medium text-tint-foreground',
                tintOf(name),
                className,
            )}
        >
            {getInitials(name)}
        </span>
    );
}
