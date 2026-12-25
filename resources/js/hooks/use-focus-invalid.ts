import { useEffect, useRef } from 'react';
import type { RefObject } from 'react';

/** The first control the server refused, fields and checkbox groups alike. */
const INVALID_CONTROL =
    '[aria-invalid="true"], fieldset[data-invalid] [role="checkbox"]';

/**
 * When the server refuses a field of a form, the focus moves to it: that
 * scrolls it into view and has a screen reader read its error.
 */
export function useFocusInvalid(
    form: RefObject<HTMLFormElement | null>,
    isProcessing: boolean,
): void {
    const wasProcessing = useRef(false);

    useEffect(() => {
        if (wasProcessing.current && !isProcessing) {
            form.current?.querySelector<HTMLElement>(INVALID_CONTROL)?.focus();
        }

        wasProcessing.current = isProcessing;
    }, [form, isProcessing]);
}
