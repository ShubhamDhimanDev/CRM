import * as React from 'react';

import { cn } from '@/lib/utils';

type SwitchProps = Omit<
    React.ComponentProps<'button'>,
    'onChange' | 'value' | 'role'
> & {
    checked: boolean;
    onCheckedChange?: (checked: boolean) => void;
};

/**
 * An on/off switch with the API of the shadcn `Switch` (`checked`,
 * `onCheckedChange`), built on a native button with `role="switch"` because
 * `@radix-ui/react-switch` is not installed. Keyboard: Space and Enter toggle.
 */
function Switch({
    checked,
    onCheckedChange,
    className,
    disabled,
    ...props
}: SwitchProps) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            data-slot="switch"
            data-state={checked ? 'checked' : 'unchecked'}
            disabled={disabled}
            onClick={() => onCheckedChange?.(!checked)}
            className={cn(
                'peer inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full border border-transparent shadow-xs transition-all outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:bg-primary data-[state=unchecked]:bg-input dark:data-[state=unchecked]:bg-input/80',
                className,
            )}
            {...props}
        >
            <span
                data-slot="switch-thumb"
                data-state={checked ? 'checked' : 'unchecked'}
                className="pointer-events-none block size-4 rounded-full bg-background ring-0 transition-transform data-[state=checked]:translate-x-[calc(100%-2px)] data-[state=unchecked]:translate-x-0 dark:data-[state=checked]:bg-primary-foreground dark:data-[state=unchecked]:bg-foreground"
            />
        </button>
    );
}

export { Switch };
