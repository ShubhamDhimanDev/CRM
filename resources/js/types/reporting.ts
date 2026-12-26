/** What a set of deals comes to; `value` as the server sent it ("1234.5000"). */
export type DealSum = { count: number; value: string };

export type MonthWon = DealSum & {
    /** Short, such as "Mar". */
    label: string;
    /** In full, such as "March 2027". */
    name: string;
};

export type StageSum = DealSum & { id: number; name: string };

export type PipelineSum = { id: number; name: string; stages: StageSum[] };

export type SalesFigures = {
    /** What deals are called here. */
    labels: { singular: string; plural: string };
    /** How many days the response time and the conversion rate look back. */
    recentDays: number;
    newToday: { count: number; url: string };
    response: {
        averageSeconds: number | null;
        answered: number;
        waiting: number;
    };
    open: DealSum & { url: string; pipelines: PipelineSum[] };
    /** This month, and the last months with this one at the end. */
    won: DealSum & { url: string; months: MonthWon[] };
    /** `rate` runs from 0 to 1; null while nothing was closed. */
    conversion: { won: number; closed: number; rate: number | null };
};
