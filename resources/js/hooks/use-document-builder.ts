import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import { useDocumentCalculation } from '@/hooks/use-document-calculation';
import type {
    CalculationRequest,
    UseDocumentCalculationReturn,
} from '@/hooks/use-document-calculation';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import {
    documentPayload,
    documentValues,
    errorsByLine,
    fingerprint,
} from '@/lib/document-builder';
import type {
    DiscountValues,
    DocumentLineValues,
    DocumentTexts,
    DocumentValues,
    EditableDocument,
} from '@/lib/document-builder';
import type { DocumentLine } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

type Options<TTexts extends DocumentTexts> = {
    document: EditableDocument;
    texts: TTexts;
    /** Whether the user may see and enter cost prices. */
    seesCost: boolean;
    calculation: CalculationRequest;
    saveRoute: RouteDefinition<'put'>;
    /** The lines in the props of the page after saving. */
    savedLines: (props: unknown) => DocumentLine[];
};

export type DocumentBuilder<TTexts extends DocumentTexts = DocumentTexts> = {
    values: DocumentValues<TTexts>;
    calculation: UseDocumentCalculationReturn;
    /** What the server refused, by field or by the key of the line. */
    errors: Record<string, string>;
    hasChanges: boolean;
    isSaving: boolean;
    seesCost: boolean;
    formElement: RefObject<HTMLFormElement | null>;
    changeTexts: (changes: Partial<TTexts>) => void;
    changeDiscount: (discount: DiscountValues) => void;
    changePromotions: (applies_promotions: boolean) => void;
    changeLine: (
        line: DocumentLineValues,
        changes: Partial<DocumentLineValues>,
    ) => void;
    /** Another order, or lines added or removed. */
    changeLines: (lines: DocumentLineValues[]) => void;
    save: (event: FormEvent) => void;
};

/**
 * The state of the form that edits a draft quote or invoice (DES-0009
 * "Quotes", TASK-0100, TASK-0110). Saving keeps what is typed; another
 * document needs another `key`.
 */
export function useDocumentBuilder<TTexts extends DocumentTexts>({
    document,
    texts,
    seesCost,
    calculation: calculationRequest,
    saveRoute,
    savedLines,
}: Options<TTexts>): DocumentBuilder<TTexts> {
    const [values, setValues] = useState(() => documentValues(document, texts));
    const [saved, setSaved] = useState(() => fingerprint(values));
    const [saveErrors, setSaveErrors] = useState<Record<string, string>>({});
    const calculation = useDocumentCalculation(
        document,
        calculationRequest,
        seesCost,
    );
    const form = useForm({});
    const formElement = useRef<HTMLFormElement>(null);
    const hasChanges = fingerprint(values) !== saved;

    useUnsavedChanges(hasChanges, saveRoute.url);
    useFocusInvalid(formElement, form.processing);

    /** Forgets what the server said about fields that are changed now. */
    function clearErrors(paths: string[]) {
        setSaveErrors((current) =>
            Object.fromEntries(
                Object.entries(current).filter(
                    ([path]) => !paths.includes(path),
                ),
            ),
        );
    }

    /** For everything that counts in the totals. */
    function changeFigures(
        changes: Partial<
            Pick<
                DocumentValues,
                | 'applies_promotions'
                | 'discount_type'
                | 'discount_value'
                | 'lines'
            >
        >,
    ) {
        const next = { ...values, ...changes };

        setValues(next);
        calculation.recalculate(next);
    }

    function changeTexts(changes: Partial<TTexts>) {
        setValues({ ...values, texts: { ...values.texts, ...changes } });
        clearErrors(Object.keys(changes));
    }

    function changeDiscount(discount: DiscountValues) {
        changeFigures(discount);
        clearErrors(Object.keys(discount));
    }

    function changeLine(
        line: DocumentLineValues,
        changes: Partial<DocumentLineValues>,
    ) {
        const fields = Object.keys(changes);
        const lines = values.lines.map((other) =>
            other.key === line.key ? { ...other, ...changes } : other,
        );

        // These two do not count in the totals.
        if (fields.every((name) => ['description', 'unit'].includes(name))) {
            setValues({ ...values, lines });
        } else {
            changeFigures({ lines });
        }

        clearErrors(fields.map((name) => `${line.key}.${name}`));
    }

    function save(event: FormEvent) {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        const sent = values;

        setSaveErrors({});
        form.transform(() => documentPayload(sent, seesCost));
        form.submit(saveRoute, {
            preserveScroll: true,
            onSuccess: ({ props }) => {
                const lines = savedLines(props);

                // The new lines have an id now; what was typed since stays.
                setSaved(fingerprint(sent));
                setValues((current) => ({
                    ...current,
                    lines: current.lines.map((line) => {
                        const position = sent.lines.findIndex(
                            ({ key }) => key === line.key,
                        );

                        return position === -1
                            ? line
                            : { ...line, id: lines[position].id };
                    }),
                }));
            },
            onError: (refused) =>
                setSaveErrors(errorsByLine(refused, sent.lines)),
        });
    }

    return {
        values,
        calculation,
        errors: { ...calculation.errors, ...saveErrors },
        hasChanges,
        isSaving: form.processing,
        seesCost,
        formElement,
        changeTexts,
        changeDiscount,
        changePromotions: (applies_promotions) =>
            changeFigures({ applies_promotions }),
        changeLine,
        changeLines: (lines) => changeFigures({ lines }),
        save,
    };
}
