import { useHttp, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import type { ReplyDraftResponse } from '@/types';
import type { RouteDefinition } from '@/wayfinder';

type Props = {
    route: RouteDefinition<'post'>;
    /** What is typed so far, which the draft is made from. */
    text: string;
    onChange: (text: string) => void;
};

/**
 * Lets AI draft the answer in a composer (DES-0045). It only fills in the
 * text; sending stays with the user. Nothing is shown while it is not
 * available.
 */
export function DraftReply({ route, text, onChange }: Props) {
    const { canDraftReplies } = usePage().props;
    const request = useHttp<Record<string, never>, ReplyDraftResponse>({});
    const [problem, setProblem] = useState<string | null>(null);
    /** What the last draft replaced, and the draft itself. */
    const [last, setLast] = useState<{ before: string; draft: string }>();

    if (!canDraftReplies) {
        return null;
    }

    async function draft() {
        setProblem(null);
        request.transform(() => ({ notes: text }));

        try {
            const answer = await request.submit(route);

            if (answer.text === null) {
                setProblem(answer.problem);

                return;
            }

            setLast({ before: text, draft: answer.text });
            onChange(answer.text);
        } catch {
            setProblem(
                'The draft could not be written. Try again in a minute.',
            );
        }
    }

    const isDraft = last !== undefined && last.draft === text;

    return (
        <div className="space-y-1 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={request.processing}
                    onClick={() => void draft()}
                >
                    <Sparkles aria-hidden="true" />
                    {request.processing ? 'Writing a draft' : 'Draft with AI'}
                </Button>
                {isDraft && last.before !== '' && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => onChange(last.before)}
                    >
                        Back to my text
                    </Button>
                )}
            </div>
            <p role="status" className="text-xs text-muted-foreground">
                {isDraft
                    ? 'Written by AI. Check it, and fill in what is in [brackets], before you send it.'
                    : 'Type a few words first to say what the answer should be. The conversation is sent to the AI service.'}
            </p>
            {problem && (
                <p role="alert" className="text-destructive">
                    {problem}
                </p>
            )}
        </div>
    );
}
