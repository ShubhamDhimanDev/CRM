import type { CursorPaginated } from './access';
import type {
    ActiveListFilter,
    ListFilterDefinition,
    ListOption,
} from './lists';

/** `App\Modules\Communications\Enums\ChannelType`. */
export type MessageChannel = 'email' | 'sms';

export type TemplateSummary = {
    key: string;
    channel: MessageChannel;
    channelLabel: string;
    label: string;
    /** Null for a channel without subjects, or when there is no text yet. */
    subject: string | null;
    /** False until someone wrote it; the message is not sent then. */
    hasText: boolean;
    isActive: boolean;
};

export type TemplatesPageProps = {
    modules: { module: string; templates: TemplateSummary[] }[];
};

export type EditedTemplate = Omit<TemplateSummary, 'subject'> & {
    subject: string;
    body: string;
};

/** `tag` is what goes into the text, such as `{{ contact.first_name }}`. */
export type MergeFieldGroup = {
    label: string;
    fields: { tag: string; label: string }[];
};

export type TemplatePreview = {
    /** Email only. */
    subject: string | null;
    /** The whole email; email only. */
    html: string | null;
    text: string;
};

export type TemplatePageProps = {
    template: EditedTemplate;
    mergeFields: MergeFieldGroup[];
    /** The newest records the message can be previewed with. */
    records: ListOption[];
    /** The saved text with sample values. */
    preview: TemplatePreview | null;
};

/** `App\Modules\Communications\Data\Settings\FollowUpSettings`. */
export type FollowUpSettingsValues = {
    /** Null asks nobody for a review. */
    review_url: string | null;
    review_interval_days: number;
    track_opens: boolean;
    campaign_emails_per_hour: number;
};

/** `App\Modules\Communications\Enums\CampaignStatus`. */
export type CampaignStatus =
    | 'draft'
    | 'scheduled'
    | 'sending'
    | 'paused'
    | 'sent';

/** What became of the emails of a campaign. */
export type CampaignResults = {
    queued: number;
    sent: number;
    failed: number;
    /** Not sent, because the customer unsubscribed meanwhile. */
    skipped: number;
    opened: number;
    unsubscribed: number;
};

export type CampaignSummary = {
    id: number;
    name: string;
    subject: string;
    status: CampaignStatus;
    statusLabel: string;
    scheduledAt: string | null;
    finishedAt: string | null;
    results: CampaignResults;
};

export type CampaignsPageProps = {
    campaigns: CursorPaginated<CampaignSummary>;
};

/** Who the filters of a campaign find (DES-0033). */
export type CampaignAudience = {
    counts: {
        matching: number;
        recipients: number;
        withoutEmail: number;
        /** Did not agree to marketing emails, or unsubscribed. */
        withoutConsent: number;
        /** Contacts whose address another one has too. */
        sameAddress: number;
    };
    filters: ListFilterDefinition[];
    active: ActiveListFilter[];
};

export type CampaignPageProps = {
    /** Null for a new one. */
    campaign: {
        id: number;
        name: string;
        subject: string;
        body: string;
        filters: ActiveListFilter[];
    } | null;
    audience: CampaignAudience;
    /** A saved filter is gone; the audience is without any filter then. */
    hasBrokenFilters: boolean;
    mergeFields: MergeFieldGroup[];
    preview: TemplatePreview | null;
    /** Where a test email goes: to the user. */
    testAddress: string;
    timezone: string;
    emailsPerHour: number;
};

export type CampaignResultsPageProps = {
    campaign: CampaignSummary & {
        body: string;
        /** Null when a user paused it, or while it is not paused. */
        pauseReason: string | null;
        startedAt: string | null;
        sentBy: string | null;
        failures: { reason: string; count: number }[];
    };
    /** Null when a filter no longer works. */
    audience: CampaignAudience | null;
    preview: TemplatePreview | null;
    timezone: string;
    emailsPerHour: number;
};
