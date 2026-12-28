import type { CSSProperties } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useCurrency } from '@/hooks/use-currency';
import { formatCompactMoney, formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { MonthWon } from '@/types';

/**
 * Won value per month as columns. The rounded amount stands on each column;
 * the full one and the number of deals show on hover and focus, and are what
 * a screen reader reads.
 */
export function WonByMonth({
    months,
    plural,
}: {
    months: MonthWon[];
    plural: string;
}) {
    const currency = useCurrency();
    const highest = Math.max(...months.map(({ value }) => Number(value)), 0);

    return (
        <ul className="grid h-64 auto-cols-fr grid-flow-col gap-1 md:h-80">
            {months.map(({ name, label, value, count }, position) => {
                const amount = formatMoney(value, currency);
                const won = `${plural} won: ${count}`;

                return (
                    <li key={name} className="min-w-0">
                        <Tooltip>
                            <TooltipTrigger
                                type="button"
                                aria-label={`${name}: ${amount}. ${won}`}
                                className="group flex h-full w-full flex-col items-center rounded-sm focus-visible:ring-2 focus-visible:ring-topbar-foreground focus-visible:outline-none"
                            >
                                <span className="flex w-full flex-1 flex-col items-center justify-end border-b border-topbar-muted/40">
                                    <span className="mb-1 text-xs whitespace-nowrap">
                                        {formatCompactMoney(value, currency)}
                                    </span>
                                    <span
                                        className={cn(
                                            'block w-6 animate-grow-up rounded-t-[4px] transition-opacity group-hover:opacity-80',
                                            // This month, still running.
                                            position === months.length - 1
                                                ? 'bg-brand-accent ring-1 ring-topbar-foreground/40'
                                                : 'bg-topbar-foreground/85',
                                        )}
                                        style={
                                            {
                                                '--stagger': position,
                                                height: `${highest > 0 ? (Number(value) / highest) * 85 : 0}%`,
                                            } as CSSProperties
                                        }
                                    />
                                </span>
                                <span className="pt-2 text-xs text-topbar-muted">
                                    {label}
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p className="font-medium">{amount}</p>
                                <p>{name}</p>
                                <p>{won}</p>
                            </TooltipContent>
                        </Tooltip>
                    </li>
                );
            })}
        </ul>
    );
}
