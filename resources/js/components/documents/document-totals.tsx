import type { ReactNode } from 'react';
import { Money } from '@/components/money';
import { shortDecimal } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { DocumentTotals as DocumentTotalsData } from '@/types';

type Props = {
    totals: DocumentTotalsData;
    currency: string;
    /** What the tax is called, such as "GST". */
    taxLabel: string;
    /** Newer figures are on their way. */
    isUpdating?: boolean;
    /** More rows below the total. */
    children?: ReactNode;
};

/** One figure in a list of totals. */
export function TotalRow({
    label,
    isStrong = false,
    children,
}: {
    label: string;
    isStrong?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'flex justify-between gap-4',
                isStrong && 'border-t pt-2 text-base font-semibold',
            )}
        >
            <dt className={cn(!isStrong && 'text-muted-foreground')}>
                {label}
            </dt>
            <dd>{children}</dd>
        </div>
    );
}

/** The figures of a quote or invoice; the margin only shows to those who get it. */
export function DocumentTotals({
    totals,
    currency,
    taxLabel,
    isUpdating = false,
    children,
}: Props) {
    const { margin } = totals;
    const amount = (value: string) => (
        <Money amount={value} currency={currency} />
    );

    return (
        <div
            aria-busy={isUpdating}
            className={cn('space-y-4 text-sm', isUpdating && 'opacity-60')}
        >
            <dl className="space-y-2">
                <TotalRow label="Subtotal">{amount(totals.subtotal)}</TotalRow>
                {Number(totals.discountTotal) !== 0 && (
                    <TotalRow
                        label={
                            totals.promotion
                                ? `Discount (${totals.promotion})`
                                : 'Discount'
                        }
                    >
                        {amount(`-${totals.discountTotal}`)}
                    </TotalRow>
                )}
                <TotalRow label={`Total without ${taxLabel}`}>
                    {amount(totals.netTotal)}
                </TotalRow>
                {totals.taxes.map((tax) => (
                    <TotalRow
                        key={`${tax.name}-${tax.percent}`}
                        label={`${tax.name} (${shortDecimal(tax.percent)}%)`}
                    >
                        {amount(tax.tax)}
                    </TotalRow>
                ))}
                <TotalRow label="Total" isStrong>
                    {amount(totals.total)}
                </TotalRow>
                {children}
            </dl>

            {margin && (
                <div className="space-y-2 rounded-xl bg-well p-4">
                    <p className="font-medium">
                        Only for staff who may see cost prices
                    </p>
                    <dl className="space-y-2">
                        <TotalRow label="Cost">{amount(margin.cost)}</TotalRow>
                        <TotalRow label="Margin">
                            {amount(margin.margin)}
                            {margin.percent !== null && ` (${margin.percent}%)`}
                        </TotalRow>
                    </dl>
                    {margin.linesWithoutCost > 0 && (
                        <p className="text-muted-foreground">
                            {margin.linesWithoutCost === 1
                                ? '1 line has no cost'
                                : `${margin.linesWithoutCost} lines have no cost`}
                            , so the margin looks higher than it is.
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
