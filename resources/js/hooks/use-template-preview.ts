import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { TemplatePreview } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

/** Waits for a pause in typing before it asks the server. */
const DELAY = 600;

type PreviewedText = {
    subject: string;
    body: string;
    /** The record to fill it with; null for sample values. */
    record: string | null;
};

export type UseTemplatePreviewReturn = {
    preview: TemplatePreview | null;
    /** `refused` and `failed` leave the last preview in place. */
    status: 'current' | 'updating' | 'refused' | 'failed';
    /** By field: `subject`, `body` or `record`. */
    errors: Record<string, string>;
    refresh: (text: PreviewedText) => void;
};

/** The message as the customer would get it, while its text is written. */
export function useTemplatePreview(
    initial: TemplatePreview | null,
    route: RouteDefinition<'post'>,
    /** Sent along with the text. */
    extra: Record<string, string> = {},
): UseTemplatePreviewReturn {
    const [preview, setPreview] = useState(initial);
    const [status, setStatus] =
        useState<UseTemplatePreviewReturn['status']>('current');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const request = useHttp<Record<string, never>, TemplatePreview>({});
    const timer = useRef<number | undefined>(undefined);
    const latest = useRef(0);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function refresh(text: PreviewedText) {
        const number = ++latest.current;

        // An older, slower answer must not replace a newer one.
        const settle = (
            result: UseTemplatePreviewReturn['status'],
            found: Record<string, string> = {},
        ) => {
            if (latest.current === number) {
                setStatus(result);
                setErrors(found);
            }
        };

        setStatus('updating');
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            request.transform(() => ({ ...extra, ...text }));
            request
                .submit(route, {
                    onSuccess: (rendered) => {
                        if (latest.current === number) {
                            setPreview(rendered);
                        }

                        settle('current');
                    },
                    onError: (refused) =>
                        settle('refused', refused as Record<string, string>),
                })
                .catch(() => settle('failed'));
        }, DELAY);
    }

    return { preview, status, errors, refresh };
}
