export type SearchResult = {
    id: number;
    title: string;
    /** What tells it apart, such as an email or a stage. */
    detail: string | null;
    /** Its page, a path without the host. */
    url: string;
};

/** The results of one record type; types without results are left out. */
export type SearchGroup = {
    key: string;
    label: string;
    results: SearchResult[];
};
