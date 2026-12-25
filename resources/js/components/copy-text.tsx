import { Check, Copy } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';

type Props = { label: string; description: string; text: string };

/** Text to take elsewhere, with a button that copies it. */
export function CopyText({ label, description, text }: Props) {
    const id = useId();
    const box = useRef<HTMLTextAreaElement>(null);
    const [copiedText, copy] = useClipboard();
    const [hasFailed, setHasFailed] = useState(false);
    const isCopied = copiedText === text;
    const Icon = isCopied ? Check : Copy;

    async function copyText() {
        const isDone = await copy(text);

        setHasFailed(!isDone);

        // Without access to the clipboard the text is ready for Ctrl+C.
        if (!isDone) {
            box.current?.select();
        }
    }

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <Label htmlFor={id}>{label}</Label>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => void copyText()}
                >
                    <Icon aria-hidden="true" />
                    {isCopied ? 'Copied' : 'Copy'}
                    <span className="sr-only"> {label}</span>
                </Button>
            </div>
            <Textarea
                ref={box}
                id={id}
                aria-describedby={`${id}-description`}
                className="font-mono break-all"
                value={text}
                readOnly
                spellCheck={false}
            />
            <p
                id={`${id}-description`}
                className="text-sm text-muted-foreground"
            >
                {description}
            </p>
            <p role="status" className="text-sm empty:hidden">
                {hasFailed && 'Select the text and copy it yourself.'}
            </p>
        </div>
    );
}
