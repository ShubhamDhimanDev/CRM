import { useHttp } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/admin/form-field';
import PasswordInput from '@/components/password-input';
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
import type { PasswordConfirmationDialogState } from '@/hooks/use-password-confirmation';
import { controlProps } from '@/lib/form-errors';
import { store } from '@/routes/password/confirm';

/**
 * Asks for the password again before a save the server only allows after a
 * recent confirmation, without leaving the page (see
 * `usePasswordConfirmation`).
 */
export function ConfirmPasswordDialog({
    open,
    onCancel,
    onConfirmed,
}: PasswordConfirmationDialogState) {
    const http = useHttp({ password: '' });

    function close() {
        http.resetAndClearErrors();
        onCancel();
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        http.submit(store(), {
            onSuccess: () => {
                http.resetAndClearErrors();
                onConfirmed();
            },
        }).catch(() =>
            http.setError(
                'password',
                'Your password could not be checked. Please try again.',
            ),
        );
    }

    return (
        <Dialog open={open} onOpenChange={(isOpen) => !isOpen && close()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-6">
                    <DialogHeader>
                        <DialogTitle>Confirm your password</DialogTitle>
                        <DialogDescription>
                            For your security, confirm your password before
                            these changes are saved. Your changes are kept.
                        </DialogDescription>
                    </DialogHeader>

                    <FormField
                        id="confirm-password"
                        label="Password"
                        error={http.errors.password}
                    >
                        <PasswordInput
                            {...controlProps(
                                'confirm-password',
                                http.errors.password,
                            )}
                            value={http.data.password}
                            onChange={(event) =>
                                http.setData('password', event.target.value)
                            }
                            autoComplete="current-password"
                            autoFocus
                            required
                        />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={http.processing}>
                            {http.processing && <Spinner />}
                            Confirm and save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
