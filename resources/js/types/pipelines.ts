import type { RecordPanel } from './contacts';
import type {
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from './custom-fields';
import type { ListOption, ListPageProps } from './lists';

export type StageType = 'open' | 'won' | 'lost';

export type AdminStage = {
    id: number;
    key: string;
    name: string;
    type: StageType;
    /** A `<module>.<name>` key, such as `quotes.quote_sent`; open stages only. */
    purpose: string | null;
    /** `value` and `cf.<key>` entries. */
    requiredFields: string[];
    archived: boolean;
    /** Deals in the stage, closed ones included. */
    deals: number;
};

export type AdminPipeline = {
    id: number;
    key: string;
    name: string;
    isDefault: boolean;
    archived: boolean;
    openDeals: number;
    stages: AdminStage[];
};

export type StagePurposeOption = {
    key: string;
    label: string;
    module: string;
    description: string;
};

export type PipelinesAdminPageProps = {
    pipelines: AdminPipeline[];
    purposes: StagePurposeOption[];
    requiredFieldOptions: ListOption[];
};

export type PipelineLabelsSettingsValues = {
    singular: string;
    plural: string;
};

export type PipelineBoardSettingsValues = {
    closed_days_shown: number;
};

export type DealPriority = 'low' | 'normal' | 'high';

export type BoardCard = {
    id: number;
    title: string;
    priority: DealPriority;
    /** A decimal string; null when the deal has no value yet. */
    value: string | null;
    contact: string;
    owner: { id: number; name: string } | null;
    stageEnteredAt: string;
    canMove: boolean;
};

/** One page of a column's cards; `nextCursor` is null on the last page. */
export type BoardCardPage = {
    cards: BoardCard[];
    nextCursor: string | null;
};

export type BoardColumn = BoardCardPage & {
    /** The stage's id. */
    id: number;
    name: string;
    type: StageType;
    /** Every deal of the column the user can see, not only the loaded cards. */
    count: number;
    value: string;
};

export type PipelineOption = { id: number; name: string };

export type StageOption = { id: number; name: string };

/** What the won and lost dialogs know of a deal, from its page or its card. */
export type ClosingDeal = { id: number; title: string; value: string | null };

/** An active reason in the lost dialog. */
export type LostReasonOption = {
    id: number;
    label: string;
    requiresNote: boolean;
};

export type AdminLostReason = LostReasonOption & {
    key: string;
    archived: boolean;
    /** Deals that are lost for it now. */
    deals: number;
};

export type LostReasonsAdminPageProps = { reasons: AdminLostReason[] };

/** An active pipeline a new deal can go to. */
export type PipelineChoice = PipelineOption & { isDefault: boolean };

export type DealsIndexPageProps = ListPageProps & {
    customFieldLayout: CustomFieldLayoutItem[];
    pipelines: PipelineChoice[];
    labels: PipelineLabelsSettingsValues;
    can: { create: boolean; export: boolean };
    /** The key of the importer the user may use, if any. */
    importer: string | null;
};

export type DealDetails = {
    id: number;
    title: string;
    status: 'open' | 'won' | 'lost';
    /** A decimal string; null when the deal has no value yet. */
    value: string | null;
    priority: DealPriority;
    contact: {
        id: number;
        displayName: string;
        email: string | null;
        phone: string | null;
        canView: boolean;
    };
    pipeline: PipelineOption;
    stage: { id: number; name: string; type: StageType };
    owner: { id: number; name: string } | null;
    team: { id: number; name: string } | null;
    stageEnteredAt: string;
    firstContactedAt: string | null;
    lastActivityAt: string | null;
    wonAt: string | null;
    lostAt: string | null;
    lostReason: string | null;
    lostNote: string | null;
    createdAt: string | null;
    customFields: CustomFieldFormValues;
    tags: { id: number; name: string; colour: string | null }[];
};

/** Latest first; `from` is null for the stage the deal started in. */
export type DealStageHistoryItem = {
    id: number;
    from: string | null;
    to: string;
    by: string | null;
    at: string;
};

/** Active users and teams a deal can be given to. */
export type DealAssignment = {
    owners: { id: number; name: string }[];
    teams: { id: number; name: string }[];
};

export type DealShowPageProps = {
    deal: DealDetails;
    stageHistory: DealStageHistoryItem[];
    panels: RecordPanel[];
    /** Loaded when the owner dialog opens. */
    assignment?: DealAssignment | null;
    /** Where the deal can be reopened; empty unless `can.reopen`. */
    openStages: StageOption[];
    customFieldLayout: CustomFieldLayoutItem[];
    labels: PipelineLabelsSettingsValues;
    can: {
        update: boolean;
        assign: boolean;
        /** Mark as won or lost: only while the deal is open. */
        close: boolean;
        /** Only while the deal is lost. */
        reopen: boolean;
        delete: boolean;
    };
};

export type BoardPageProps = {
    pipeline: PipelineOption;
    /** Active pipelines, in order. */
    pipelines: PipelineChoice[];
    columns: BoardColumn[];
    closedDaysShown: number;
    /** The deal fields a move may have to ask for. */
    customFieldLayout: CustomFieldLayoutItem[];
    labels: PipelineLabelsSettingsValues;
    can: { create: boolean };
};
