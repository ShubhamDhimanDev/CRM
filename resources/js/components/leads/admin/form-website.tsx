import { useRef, useState } from 'react';
import { rotateKey } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { CopyText } from '@/components/copy-text';
import { SourceSwitch } from '@/components/leads/admin/source-switch';
import { Button } from '@/components/ui/button';
import type { FormWebsite as Website, LeadSourceDetails } from '@/types';

type Props = { source: LeadSourceDetails; website: Website };

/** Puts a form on a website: its switch, the code to copy and its key. */
export function FormWebsite({ source, website }: Props) {
    const [isRotating, setIsRotating] = useState(false);
    const rotateButton = useRef<HTMLButtonElement>(null);

    return (
        <section
            className="space-y-6 rounded-lg border p-4"
            aria-labelledby="form-website"
        >
            <div className="flex items-start justify-between gap-4">
                <div className="space-y-1">
                    <h3 id="form-website" className="font-medium">
                        On your website
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {source.isActive
                            ? 'The form is on and takes leads.'
                            : 'The form is off: the website shows nothing in its place.'}
                    </p>
                </div>
                <SourceSwitch source={source} />
            </div>

            <CopyText
                label="Code for the website"
                description="Paste it where the form should appear. A changed form shows on the website within 5 minutes."
                text={website.snippet}
            />
            <CopyText
                label="Address for your own form"
                description="Only when the website has its own form: let it post to this address, with the field names below."
                text={website.address}
            />

            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4">
                <p className="text-sm text-muted-foreground">
                    Getting spam on this form? A new key stops the old code.
                </p>
                <Button
                    ref={rotateButton}
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setIsRotating(true)}
                >
                    Make a new key
                </Button>
            </div>

            {isRotating && (
                <ConfirmActionDialog
                    title="Make a new key?"
                    description="The code now on the website stops working at once. The form is gone from the website until you paste the new code there."
                    submitLabel="Make a new key"
                    action={rotateKey(source.id)}
                    errorKey="source"
                    onClose={() => setIsRotating(false)}
                    onReturnFocus={() => rotateButton.current?.focus()}
                />
            )}
        </section>
    );
}
