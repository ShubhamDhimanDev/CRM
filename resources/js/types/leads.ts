import type { ListOption, ListPageProps } from './lists';
import type { MergeFieldGroup, TemplatePreview } from './templates';

export type LeadSourceType =
    | 'form'
    | 'ad_platform'
    | 'chat'
    | 'manual'
    | 'import'
    | 'phone';

export type LeadSourceSummary = {
    id: number;
    name: string;
    type: LeadSourceType;
    typeLabel: string;
    /** Null means the default pipeline. */
    pipeline: string | null;
    /** How many fields are mapped. */
    fields: number;
    isActive: boolean;
    /** Manual entry and import, which are always on. */
    isBuiltIn: boolean;
    isArchived: boolean;
};

export type LeadSourcesPageProps = {
    /** The names of the connected ad platforms whose forms can be fetched. */
    adPlatforms: string[];
    sources: LeadSourceSummary[];
};

export type FormFieldValues = {
    /** The name the website posts. */
    name: string;
    /** Where it goes, such as `contact.email` or `cf.size`. */
    target: string;
    /** Null means the target's own label. */
    label: string | null;
    required: boolean;
};

export type FieldTargetGroup = { label: string; options: ListOption[] };

export type LeadSourceDetails = {
    id: number;
    name: string;
    pipelineId: number | null;
    isActive: boolean;
    isArchived: boolean;
    fields: FormFieldValues[];
    defaultTags: string[];
    defaultChannel: string | null;
    captcha: boolean;
    honeypot: string;
    allowedOrigins: string[];
    successUrl: string | null;
    submitLabel: string | null;
    /** Whether visitors are asked if an unfinished form may be kept. */
    keepUnfinished: boolean;
    consentText: string;
    /** Whether visitors can look for products above the form. */
    finder: boolean;
    /** Keys of the catalogue's custom fields they choose by. */
    finderFields: string[];
    finderPrices: boolean;
};

/** What a form's website needs. */
export type FormWebsite = {
    snippet: string;
    /** Where the website's own form posts to. */
    address: string;
};

export type LeadSourcePageProps = {
    type: LeadSourceType;
    /** Null on the page that adds a form. */
    source: LeadSourceDetails | null;
    website: FormWebsite | null;
    /** Leads of an ad platform's form that came while it was off. */
    refusedLeads: number;
    targets: FieldTargetGroup[];
    pipelines: ListOption[];
    channels: ListOption[];
    finder: {
        /** False while the catalogue is switched off. */
        isAvailable: boolean;
        fields: ListOption[];
        maxFields: number;
    };
    isCaptchaConnected: boolean;
    defaultHoneypot: string;
    defaultConsentText: string;
};

/** Only the conditions that are set; all of them must hold. */
export type ChannelConditions = {
    click_ids?: string[];
    utm_medium?: string[];
    utm_source?: string[];
    referrer_domains?: string[];
    source_types?: string[];
    has_referrer?: boolean;
    has_utm?: boolean;
};

export type ChannelRuleSummary = {
    id: number;
    name: string;
    conditions: ChannelConditions;
    channel: string;
    channelLabel: string;
    isActive: boolean;
};

export type ChannelRulesPageProps = {
    rules: ChannelRuleSummary[];
    channels: ListOption[];
    sourceTypes: ListOption[];
    clickIds: string[];
};

export type ServiceAreaSummary = {
    id: number;
    name: string;
    postcodes: number;
    localities: number;
    isArchived: boolean;
};

export type ServiceAreasPageProps = { areas: ServiceAreaSummary[] };

/** Postcodes with runs written as ranges, such as "2000-2234". */
export type ServiceAreaPlaces = { postcodes: string[]; localities: string[] };

export type AssignmentStrategy = 'round_robin' | 'fixed';

/** Archived or deactivated ones are gone: kept where used, not offered. */
export type AssignmentOption = ListOption & { isGone: boolean };

export type AssignmentChoices = {
    people: AssignmentOption[];
    teams: AssignmentOption[];
    pipelines: AssignmentOption[];
    sources: AssignmentOption[];
    serviceAreas: AssignmentOption[];
    channels: AssignmentOption[];
};

/** All that are set must hold; an empty one always does. */
export type AssignmentConditions = {
    pipelines: string[];
    sources: string[];
    service_areas: string[];
    channels: string[];
};

export type AssignmentRuleSummary = {
    id: number;
    name: string;
    strategy: AssignmentStrategy;
    /** User ids in the order they take turns. */
    users: string[];
    /** Null means the new owner's primary team. */
    teamId: string | null;
    conditions: AssignmentConditions;
    isActive: boolean;
    isArchived: boolean;
};

/** Who gets a lead that no rule matches. */
export type AssignmentDefaults = {
    ownerId: string | null;
    teamId: string | null;
};

export type AssignmentRulesPageProps = {
    rules: AssignmentRuleSummary[];
    defaults: AssignmentDefaults;
    choices: AssignmentChoices;
};

export type SubmissionsPageProps = ListPageProps;

export type LeadChannel = {
    key: string;
    label: string;
    group: 'paid' | 'organic' | 'direct' | 'referral' | 'other';
};

export type LeadChannelsSettingsValues = { channels: LeadChannel[] };

export type LeadCaptureSettingsValues = {
    dedupe_window_hours: number;
    manual_source_id: number | null;
    chat_quiet_days: number;
};

export type ConversionSettingsValues = {
    enabled: boolean;
    qualified_stage_ids: number[];
};

export type ConversionOverview = {
    /** The connected ad platforms events go to. */
    platforms: string[];
    connectUrl: string | null;
    stages: { value: number; label: string; pipeline: string }[];
    recent: {
        id: number;
        event: string;
        status: 'queued' | 'sent' | 'failed' | 'skipped';
        statusLabel: string;
        error: string | null;
        occurredAt: string;
        /** Null when the user may not see the deal. */
        deal: { title: string; url: string } | null;
    }[];
};

export type LeadEscalationSettingsValues = {
    enabled: boolean;
    minutes: number;
    reassign: boolean;
};

export type ScoreBand = {
    key: string;
    label: string;
    min_score: number;
    alerts_managers: boolean;
};

/** A band as records show it; `rank` 0 is the highest. */
export type ScoreBandBadge = { key: string; label: string; rank: number };

export type ScoringRuleKind = 'channel' | 'source' | 'field' | 'response';

/** One of `values` is enough; a number field has `at_least` instead. */
export type ScoringRule = {
    kind: ScoringRuleKind;
    field: string | null;
    values: string[];
    at_least: number | null;
    points: number;
};

export type LeadScoringSettingsValues = {
    enabled: boolean;
    bands: ScoreBand[];
    rules: ScoringRule[];
};

export type ScoringField = {
    key: string;
    label: string;
    isNumber: boolean;
    options: ListOption[];
};

export type ScoringChoices = {
    channels: ListOption[];
    sources: ListOption[];
    responses: ListOption[];
    fields: ScoringField[];
};

export type EmailSequenceSummary = {
    id: number;
    name: string;
    /** With its pipeline, such as `Sales: Proposal sent`. */
    stage: string;
    /** Archived, so no deal enters it any more. */
    isStageGone: boolean;
    isActive: boolean;
    stopsOnReply: boolean;
    emails: number;
    sent: number;
    opened: number;
};

export type SequenceEmail = {
    id: number;
    wait_value: number;
    wait_unit: 'hours' | 'days';
    /** Local time of day, for a wait in days. */
    send_at: string | null;
    subject: string;
    body: string;
    sent: number;
    opened: number;
};

export type EmailSequencePageProps = {
    /** Null for a new one. */
    sequence: {
        id: number;
        name: string;
        stage_id: string;
        stops_on_reply: boolean;
        isActive: boolean;
        emails: SequenceEmail[];
    } | null;
    stages: ListOption[];
    mergeFields: MergeFieldGroup[];
    /** The newest deals an email can be previewed with. */
    records: ListOption[];
    /** The first saved email with sample values. */
    preview: TemplatePreview | null;
    timezone: string;
    emailsMax: number;
};
