import { ScoreBandBadge } from '@/components/leads/score-band-badge';
import type { ScoreBandBadge as Band } from '@/types';

export type DealScorePanelProps = {
    /** 0 to 100. */
    score: number;
    band: Band;
    reasons: { label: string; points: number }[];
};

/** How promising a deal is, and what gave the points (Leads). */
export function DealScorePanel({ score, band, reasons }: DealScorePanelProps) {
    return (
        <div className="space-y-4">
            <div className="flex items-center gap-3">
                <p className="text-3xl leading-none font-medium tabular-nums">
                    {score}
                    <span className="text-sm text-muted-foreground">
                        {' '}
                        of 100
                    </span>
                </p>
                <ScoreBandBadge band={band} />
            </div>
            {reasons.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nothing gave this lead points yet.
                </p>
            ) : (
                <ul className="divide-y text-sm">
                    {reasons.map(({ label, points }, index) => (
                        <li
                            key={index}
                            className="flex items-baseline justify-between gap-4 py-2"
                        >
                            <span className="min-w-0 break-words">{label}</span>
                            <span className="font-medium tabular-nums">
                                {points > 0 ? `+${points}` : points}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
