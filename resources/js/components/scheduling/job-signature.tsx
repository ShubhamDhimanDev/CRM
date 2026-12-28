import { useForm } from '@inertiajs/react';
import { PenLine } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    sign,
    signature as signatureFile,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/JobSheetController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { ListCell } from '@/components/data-table/list-cell';
import { Section } from '@/components/record-details';
import {
    clearSignature,
    SignaturePad,
} from '@/components/scheduling/signature-pad';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { controlProps, describedBy, fieldError } from '@/lib/form-errors';
import type { JobSheet } from '@/types';

type Props = {
    bookingId: number;
    customer: string;
    signature: JobSheet['signature'];
    statement: string;
    canSign: boolean;
};

/** The signature of the customer, drawn on the technician's screen. */
export function JobSignature({
    bookingId,
    customer,
    signature,
    statement,
    canSign,
}: Props) {
    const [isSigning, setIsSigning] = useState(false);
    const section = useRef<HTMLDivElement>(null);

    return (
        <Section id="job-signature" title="Signature">
            <div ref={section} tabIndex={-1} className="space-y-4 outline-none">
                {signature ? (
                    <figure className="space-y-2 text-sm">
                        <img
                            // A new signature has the same address.
                            src={signatureFile.url(bookingId, {
                                query: { at: signature.signedAt ?? '' },
                            })}
                            alt={`Signature of ${signature.name}`}
                            className="w-full max-w-sm rounded-lg border bg-white"
                        />
                        <figcaption>
                            <span className="font-medium">
                                {signature.name}
                            </span>
                            <span className="block text-muted-foreground">
                                <ListCell
                                    type="date"
                                    value={signature.signedAt}
                                />
                                {signature.statement &&
                                    `: ${signature.statement}`}
                            </span>
                        </figcaption>
                    </figure>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Not signed yet.
                    </p>
                )}

                {canSign && (
                    <Button
                        type="button"
                        variant="outline"
                        className="w-full sm:w-auto"
                        onClick={() => setIsSigning(true)}
                    >
                        <PenLine aria-hidden="true" />
                        {signature ? 'Sign again' : 'Let the customer sign'}
                    </Button>
                )}
            </div>

            {isSigning && (
                <SignDialog
                    bookingId={bookingId}
                    customer={customer}
                    statement={statement}
                    onClose={() => setIsSigning(false)}
                    onReturnFocus={() => section.current?.focus()}
                />
            )}
        </Section>
    );
}

function SignDialog({
    bookingId,
    customer,
    statement,
    onClose,
    onReturnFocus,
}: {
    bookingId: number;
    customer: string;
    statement: string;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const form = useForm({ name: customer, file: null as File | null });
    const canvas = useRef<HTMLCanvasElement>(null);
    const [hasDrawn, setHasDrawn] = useState(false);

    async function submit() {
        const blob = hasDrawn
            ? await new Promise<Blob | null>((resolve) => {
                  canvas.current?.toBlob(resolve, 'image/png');
              })
            : null;

        form.transform(({ name }) => ({
            name,
            file:
                blob &&
                new File([blob], 'signature.png', { type: 'image/png' }),
        }));
        form.submit(sign(bookingId), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title="Signature"
            description={statement}
            submitLabel="Save signature"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'booking')}
            onSubmit={() => void submit()}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="signature"
                label="Sign here"
                error={form.errors.file}
            >
                <SignaturePad
                    canvas={canvas}
                    describedBy={describedBy('signature')}
                    onDraw={() => {
                        setHasDrawn(true);
                        form.clearErrors('file');
                    }}
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="justify-self-start"
                    disabled={!hasDrawn}
                    onClick={() => {
                        clearSignature(canvas.current);
                        setHasDrawn(false);
                    }}
                >
                    Clear
                </Button>
            </FormField>
            <FormField
                id="name"
                label="Name of who signs"
                error={form.errors.name}
            >
                <Input
                    {...controlProps('name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={150}
                    required
                />
            </FormField>
        </FormDialog>
    );
}
