import type { ComponentType } from 'react';
import type { TimelineEntry } from '@/types';

/**
 * The frontend side of the timeline entry type registry: a module that
 * registers a type with its own display component adds it here under the
 * same name. Any other type shows its summary line and text.
 */
type EntryComponent = ComponentType<{ entry: TimelineEntry }>;

const components: Record<string, EntryComponent> = {
    'activities/note': NoteContent,
    'activities/call': CallContent,
    'leads/captured': CapturedLeadContent,
};

/** What an entry says, by the display component its type names. */
export function EntryContent({ entry }: { entry: TimelineEntry }) {
    const Component =
        (entry.component === null ? undefined : components[entry.component]) ??
        SummaryContent;

    return <Component entry={entry} />;
}

function Summary({ children }: { children: string }) {
    return <p className="font-medium break-words">{children}</p>;
}

/** Text a person wrote, set apart from what the system says. */
function Written({ children }: { children: string }) {
    return (
        <p className="rounded-xl bg-muted px-3.5 py-2 break-words whitespace-pre-line">
            {children}
        </p>
    );
}

function SummaryContent({ entry }: { entry: TimelineEntry }) {
    return (
        <>
            <Summary>{entry.summary}</Summary>
            {entry.body && (
                <p className="break-words whitespace-pre-line">{entry.body}</p>
            )}
        </>
    );
}

/** The summary of a note is its first line, so only the whole note shows. */
function NoteContent({ entry }: { entry: TimelineEntry }) {
    return (
        <>
            <Summary>{entry.label}</Summary>
            <Written>{entry.body ?? entry.summary}</Written>
        </>
    );
}

function CallContent({ entry }: { entry: TimelineEntry }) {
    return (
        <>
            <Summary>{entry.summary}</Summary>
            {entry.body && <Written>{entry.body}</Written>}
        </>
    );
}

/** An enquiry: its message, and the answers that did not fit their fields. */
function CapturedLeadContent({ entry }: { entry: TimelineEntry }) {
    const skipped = entry.properties.skipped_fields;

    return (
        <>
            <Summary>{entry.summary}</Summary>
            {entry.body && <Written>{entry.body}</Written>}
            {Array.isArray(skipped) && skipped.length > 0 && (
                <p className="break-words text-muted-foreground">
                    Left out because the answer did not fit the field:{' '}
                    {skipped.join(', ')}
                </p>
            )}
        </>
    );
}
