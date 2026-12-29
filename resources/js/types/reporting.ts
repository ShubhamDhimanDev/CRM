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

/** What a period, or one group of deals in it, comes to. */
export type ReportFigures = {
    name: string;
    leads: number;
    /** The average time to the first contact; null while there is none. */
    responseSeconds: number | null;
    won: number;
    lost: number;
    /** From 0 to 1; null while nothing was closed. */
    winRate: number | null;
    /** As the server sent it ("1234.5000"). */
    value: string;
    /** Null without ad spend, or for a user who may not see it. */
    ads: AdFigures | null;
};

/** What ads cost next to what they brought in; amounts as the server sent them. */
export type AdFigures = {
    spend: string;
    /** Null while they brought no lead, or when it cannot be told. */
    costPerLead: string | null;
    /** How many times the spend was won back. */
    returnOnSpend: number | null;
};

/** Ad spend as its form takes it. */
export type AdSpendEntry = {
    id: number;
    /** `YYYY-MM-DD`, both included. */
    first_day: string;
    last_day: string;
    channel: string;
    campaign: string | null;
    amount: string;
    note: string | null;
};

export type ReportTableData = {
    key: string;
    label: string;
    /** The heading of the names. */
    nameLabel: string;
    rows: ReportFigures[];
};

export type ReportLink = { type: string; label: string };

export type ReportPeriodState = {
    choice: string;
    /** `YYYY-MM-DD`, both included. */
    from: string;
    to: string;
    /** For people, such as "1 Dec 2026 - 28 Dec 2026". */
    label: string;
    before: string;
};

export type ReportSummarySettingsValues = {
    enabled: boolean;
    frequency: 'weekly' | 'monthly';
    /** ISO: 1 is Monday. */
    weekday: number;
    /** `HH:MM` in the install timezone. */
    send_at: string;
    /** User ids; none means the owners. */
    recipients: number[];
};
