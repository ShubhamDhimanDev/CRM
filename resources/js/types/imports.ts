import type { ListOption } from './lists';

/** The props of the CSV import pages (TASK-0081). */

export type ImportRun = {
    id: number;
    /** What it imports, such as "Contacts". */
    importer: string;
    fileName: string;
    status: {
        value:
            | 'pending'
            | 'mapping'
            | 'queued'
            | 'running'
            | 'completed'
            | 'failed'
            | 'cancelled';
        label: string;
    };
    /** Whether it still waits for its mapping, a worker or its other rows. */
    isOpen: boolean;
    canResume: boolean;
    failureReason: string | null;
    counts: {
        total: number;
        processed: number;
        created: number;
        updated: number;
        rejected: number;
    };
    /** Signed; null while there is no finished report. */
    reportUrl: string | null;
    createdAt: string | null;
    finishedAt: string | null;
};

export type ImportField = {
    key: string;
    label: string;
    group: string;
    /** Whether more than one column can go to it. */
    takesSeveral: boolean;
    /** Whether a new record without it is rejected. */
    isRequired: boolean;
};

export type ImportOptionValue = string | boolean | null;

export type ImportOption = {
    key: string;
    label: string;
    /** Null for a yes or no option. */
    choices: ListOption[] | null;
    default: ImportOptionValue;
    /** What choosing nothing means; null when a choice is required. */
    emptyLabel: string | null;
    help: string | null;
};

export type ImportSetup = {
    preview: {
        columns: string[];
        rows: string[][];
        /** The suggested field key of each column. */
        mapping: (string | null)[];
    };
    fields: ImportField[];
    /** At least one of these needs a column. */
    identifyingFields: string[];
    options: ImportOption[];
};

export type ImportsIndexPageProps = {
    importers: { key: string; label: string }[];
    selected: string;
    limits: { megabytes: number; rows: number };
    runs: ImportRun[];
};

export type ImportShowPageProps = {
    run: ImportRun;
    /** Null once the import has started. */
    setup: ImportSetup | null;
};
