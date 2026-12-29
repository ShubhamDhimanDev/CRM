import type { ListOption } from './lists';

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
};
