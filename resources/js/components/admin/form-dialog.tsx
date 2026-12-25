import { useRef } from 'react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';

type Props = {
    title: string;
    description: ReactNode;
    submitLabel: string;
    /** Where "Cancel" could be taken for the action itself. */
    closeLabel?: string;
    isDestructive?: boolean;
    isProcessing: boolean;
    /** A server error that belongs to no field. */
    error?: string;
    onSubmit: () => void;
    onClose: () => void;
    /**
     * Moves the keyboard focus back after closing. The dialog has no Radix
     * trigger of its own, so without this the focus would be lost.
     */
    onReturnFocus: () => void;
    children?: ReactNode;
};

/**
 * A form or confirmation in a dialog. Mount it only while it is open, so it
 * starts from the current values every time. When the server refuses a
 * field, the focus moves to it: that scrolls it into view and has a screen
 * reader read its error.
 */
export function FormDialog({
    title,
    description,
    submitLabel,
    closeLabel = 'Cancel',
    isDestructive = false,
    isProcessing,
    error,
    onSubmit,
    onClose,
    onReturnFocus,
    children,
}: Props) {
    const formElement = useRef<HTMLFormElement>(null);

    useFocusInvalid(formElement, isProcessing);

    function submit(event: FormEvent) {
        event.preventDefault();
        onSubmit();
    }

    return (
        <Dialog open onOpenChange={(isOpen) => !isOpen && onClose()}>
            <DialogContent
                className="max-h-[90vh] overflow-y-auto"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    onReturnFocus();
                }}
            >
                <form
                    ref={formElement}
                    onSubmit={submit}
                    className="grid min-w-0 gap-6"
                    autoComplete="off"
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>

                    {children}

                    <InputError role="alert" message={error} />

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={onClose}
                        >
                            {closeLabel}
                        </Button>
                        <Button
                            type="submit"
                            variant={isDestructive ? 'destructive' : 'default'}
                            disabled={isProcessing}
                        >
                            {isProcessing && <Spinner />}
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
