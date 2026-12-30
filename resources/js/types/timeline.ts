export type TimelineEntry = {
    id: number;
    type: string;
    label: string;
    icon: string;
    /** The component that shows the entry; null for the summary line. */
    component: string | null;
    summary: string;
    body: string | null;
    properties: Record<string, unknown>;
    occurredAt: string;
    actor: { id: number; name: string } | null;
    canEdit: boolean;
    canDelete: boolean;
};

/** The record a timeline belongs to: its morph alias, such as `pipelines.deal`. */
export type TimelineRecord = { type: string; id: number };

export type CallOption = { value: string; label: string };

export type CallOptions = {
    directions: CallOption[];
    outcomes: CallOption[];
};

export type TimelinePage = {
    data: TimelineEntry[];
    next_cursor: string | null;
    callOptions: CallOptions;
    /** Null while no phone service is connected (DES-0034). */
    clickToCall: 'ready' | 'no_own_phone' | null;
};
