import { SelectField } from '@/components/admin/select-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import type { UseTemplatePreviewReturn } from '@/hooks/use-template-preview';
import { smsLength } from '@/lib/sms-segments';
import type { ListOption } from '@/types';

type Props = {
    result: UseTemplatePreviewReturn;
    records: ListOption[];
    /** Null for sample values. */
    record: string | null;
    onRecordChange: (record: string | null) => void;
    onRetry: () => void;
};

/** How many SMS the text takes, because the provider charges each. */
function SmsLengthNote({ text }: { text: string }) {
    const { characters, segments, unusual } = smsLength(text);

    return (
        <p className="border-t p-3 text-sm text-muted-foreground">
            {characters} characters, sent as {segments} SMS. The number changes
            with the values that are filled in.
            {unusual.length > 0 &&
                ` These characters make each SMS shorter: ${unusual.slice(0, 10).join(' ')}`}
        </p>
    );
}

/**
 * The message as the customer gets it. The email stands in a frame without
 * any rights: its links and scripts do nothing here.
 */
export function TemplatePreview({
    result: { preview, status, errors },
    records,
    record,
    onRecordChange,
    onRetry,
}: Props) {
    return (
        <section className="space-y-4">
            <Heading
                variant="small"
                title="Preview"
                description="How the customer gets it, with the text above. Links do not open here."
            />
            {records.length > 0 && (
                <SelectField
                    id="preview-record"
                    label="Fill it with"
                    description="The newest ones. A link that was not sent yet stays empty."
                    options={records}
                    value={record}
                    onChange={onRecordChange}
                    emptyLabel="Sample values"
                    error={errors.record}
                />
            )}

            <div role="status" className="text-sm text-muted-foreground">
                {status === 'refused' &&
                    preview !== null &&
                    'This is the last version without a mistake.'}
                {status === 'failed' && (
                    <span className="flex flex-wrap items-center gap-2">
                        The preview could not be made.
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={onRetry}
                        >
                            Try again
                        </Button>
                    </span>
                )}
            </div>

            {preview === null ? (
                <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                    The preview shows here once the text is complete.
                </p>
            ) : (
                <div className="overflow-hidden rounded-lg border">
                    {preview.subject !== null && (
                        <p className="border-b p-3 text-sm break-words">
                            <span className="text-muted-foreground">
                                Subject:{' '}
                            </span>
                            {preview.subject}
                        </p>
                    )}
                    {preview.html === null ? (
                        <>
                            <p className="p-3 text-sm break-words whitespace-pre-wrap">
                                {preview.text}
                            </p>
                            <SmsLengthNote text={preview.text} />
                        </>
                    ) : (
                        <iframe
                            title="Preview of the email"
                            srcDoc={preview.html}
                            sandbox=""
                            referrerPolicy="no-referrer"
                            className="h-[36rem] w-full bg-white"
                        />
                    )}
                </div>
            )}
        </section>
    );
}
