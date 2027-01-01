import { Form } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import DealSummaryController from '@/actions/App/Modules/Ai/Http/Controllers/DealSummaryController';
import { Button } from '@/components/ui/button';

export type DealSummaryPanelProps = {
    dealId: number;
    /** Who writes it, such as "Claude (Anthropic)"; null while it cannot. */
    service: string | null;
    summary: {
        text: string;
        writtenAt: string;
        /** Whether something happened since. */
        hasNews: boolean;
    } | null;
};

const writtenOn = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

/** What an AI service made of the deal, when somebody asks (DES-0045). */
export function DealSummaryPanel({
    dealId,
    service,
    summary,
}: DealSummaryPanelProps) {
    return (
        <div className="space-y-3 text-sm">
            {summary ? (
                <>
                    <p className="break-words whitespace-pre-line">
                        {summary.text}
                    </p>
                    <p className="text-muted-foreground">
                        {`Written by AI on ${writtenOn.format(new Date(summary.writtenAt))}. It can be wrong.`}
                        {summary.hasNews &&
                            ' Something happened on this deal since.'}
                    </p>
                </>
            ) : (
                <p className="text-muted-foreground">
                    {`Get the notes, calls and messages of this deal in a few lines. They are sent to ${service ?? 'the AI service'} for that.`}
                </p>
            )}
            {service && (
                <Form
                    action={DealSummaryController(dealId)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <>
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={processing}
                            >
                                <Sparkles aria-hidden="true" />
                                {summary
                                    ? 'Write it again'
                                    : 'Sum up this deal'}
                            </Button>
                            <p
                                role="status"
                                className="mt-1 text-xs text-muted-foreground"
                            >
                                {processing &&
                                    'Writing, this can take a minute'}
                            </p>
                        </>
                    )}
                </Form>
            )}
        </div>
    );
}
