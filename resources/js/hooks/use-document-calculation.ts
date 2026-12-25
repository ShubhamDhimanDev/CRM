import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    errorsByLine,
    previewPayload,
    savedLineKey,
} from '@/lib/document-builder';
import type {
    DocumentLineValues,
    DocumentValues,
    EditableDocument,
} from '@/lib/document-builder';
import type {
    DocumentLineTotals,
    DocumentPreview,
    DocumentTotals,
} from '@/types';
import type { RouteDefinition } from '@/wayfinder';

/** Waits for a pause in typing before it asks the server. */
const DELAY = 400;

export type CalculationStatus =
    /** The figures belong to what is on the page. */
    | 'current'
    | 'updating'
    /** The server refused a value; the figures are those of before. */
    | 'refused'
    | 'failed';

/** Where the server works out the totals. */
export type CalculationRequest = {
    route: RouteDefinition<'post'>;
    /** What the route needs besides the content. */
    data?: Record<string, number>;
};

export type UseDocumentCalculationReturn = {
    totals: DocumentTotals;
    /** By the key of the line; a line just added has none yet. */
    lineTotals: Partial<Record<string, DocumentLineTotals>>;
    status: CalculationStatus;
    /** By the key of the line, such as `new-3.quantity`. */
    errors: Record<string, string>;
    recalculate: (values: DocumentValues) => void;
};

const byLine = (
    lines: Pick<DocumentLineValues, 'key'>[],
    totals: DocumentLineTotals[],
) => Object.fromEntries(lines.map(({ key }, index) => [key, totals[index]]));

/**
 * The figures in the form of a quote or invoice. The server works them out while the user
 * types (DES-0009 M7), exactly as it does on saving; until its answer comes
 * the last ones stay.
 */
export function useDocumentCalculation(
    document: EditableDocument,
    { route, data }: CalculationRequest,
    seesCost: boolean,
): UseDocumentCalculationReturn {
    const [figures, setFigures] = useState(() => ({
        totals: document.totals,
        lineTotals: byLine(
            document.lines.map(({ id }) => ({ key: savedLineKey(id) })),
            document.lines,
        ),
    }));
    const [status, setStatus] = useState<CalculationStatus>('current');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const request = useHttp<Record<string, never>, DocumentPreview>({});
    const timer = useRef<number | undefined>(undefined);
    const latest = useRef(0);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function recalculate(values: DocumentValues) {
        const number = ++latest.current;

        // An older, slower answer must not replace a newer one.
        const settle = (result: CalculationStatus, found = {}) => {
            if (latest.current === number) {
                setStatus(result);
                setErrors(found);
            }
        };

        setStatus('updating');
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            request.transform(() => ({
                ...previewPayload(values, seesCost),
                ...data,
            }));
            request
                .submit(route, {
                    onSuccess: ({ lines, totals }) => {
                        if (latest.current === number) {
                            setFigures({
                                totals,
                                lineTotals: byLine(values.lines, lines),
                            });
                        }

                        settle('current');
                    },
                    onError: (refused) =>
                        settle(
                            'refused',
                            errorsByLine(
                                refused as Record<string, string>,
                                values.lines,
                            ),
                        ),
                })
                .catch(() => settle('failed'));
        }, DELAY);
    }

    return { ...figures, status, errors, recalculate };
}
