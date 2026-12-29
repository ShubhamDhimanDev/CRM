import { index as adSpendIndex } from '@/actions/App/Modules/Reporting/Http/Controllers/AdSpendController';
import { PillNav } from '@/components/pill-nav';
import type { ReportLink } from '@/types';

type Props = {
    reports: ReportLink[];
    urlOf: (type: string) => string;
    /** Whether the user may see what was spent on ads. */
    hasAdSpend: boolean;
    current: string;
};

/** Links between the reports and the ad spend behind them. */
export function ReportNav({ reports, urlOf, hasAdSpend, current }: Props) {
    return (
        <PillNav
            label="Reports"
            items={[
                ...reports.map(({ type, label }) => ({
                    title: label,
                    href: urlOf(type),
                })),
                ...(hasAdSpend
                    ? [{ title: 'Ad spend', href: adSpendIndex.url() }]
                    : []),
            ]}
            current={current}
        />
    );
}
