import type { ReactNode } from 'react';
import { useSlidingIndicator } from '@/hooks/use-sliding-indicator';
import { cn } from '@/lib/utils';

type Props<TValue extends string> = {
    /** What they choose, for screen readers. */
    label: string;
    options: { value: TValue; label: ReactNode }[];
    value: TValue;
    onChange: (value: TValue) => void;
    className?: string;
};

/** A row of pills of which one is chosen; its mark slides to the next. */
export function FilterPills<TValue extends string>({
    label,
    options,
    value,
    onChange,
    className,
}: Props<TValue>) {
    const row = useSlidingIndicator<HTMLDivElement>(value);

    return (
        <div
            ref={row}
            role="group"
            aria-label={label}
            className={cn(
                '-mx-1 scrollbar-none flex max-w-full gap-1 overflow-x-auto p-1',
                className,
            )}
        >
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    aria-pressed={option.value === value}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'relative h-10 shrink-0 rounded-full px-5 text-sm whitespace-nowrap transition-[color,scale] outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 active:scale-[0.97]',
                        option.value === value
                            ? 'font-medium text-card-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {option.value === value && (
                        <span
                            data-indicator
                            aria-hidden="true"
                            className="absolute inset-0 rounded-full bg-card shadow-panel"
                        />
                    )}
                    <span className="relative inline-flex items-center gap-2">
                        {option.label}
                    </span>
                </button>
            ))}
        </div>
    );
}
