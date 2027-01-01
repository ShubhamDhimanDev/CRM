/** AI help page props (DES-0045). */

export type AiSettingsValues = {
    summaries: boolean;
    drafts: boolean;
    about_business: string | null;
};

/** One of the two is null. */
export type ReplyDraftResponse = {
    text: string | null;
    problem: string | null;
};
