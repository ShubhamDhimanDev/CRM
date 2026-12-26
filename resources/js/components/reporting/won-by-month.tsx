import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useCurrency } from '@/hooks/use-currency';
import { formatCompactMoney, formatMoney } from '@/lib/money';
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
        <ul className="grid h-56 auto-cols-fr grid-flow-col gap-1">
            {months.map(({ name, label, value, count }) => {
                const amount = formatMoney(value, currency);
                const won = `${plural} won: ${count}`;

                return (
                    <li key={name} className="min-w-0">
                        <Tooltip>
                            <TooltipTrigger
                                type="button"
                                aria-label={`${name}: ${amount}. ${won}`}
                                className="group flex h-full w-full flex-col items-center rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span className="flex w-full flex-1 flex-col items-center justify-end border-b">
                                    <span className="mb-1 text-xs whitespace-nowrap">
                                        {formatCompactMoney(value, currency)}
                                    </span>
                                    <span
                                        className="block w-6 rounded-t-sm bg-primary group-hover:opacity-80"
                                        style={{
                                            height: `${highest > 0 ? (Number(value) / highest) * 85 : 0}%`,
                                        }}
                                    />
                                </span>
                                <span className="pt-2 text-xs text-muted-foreground">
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
