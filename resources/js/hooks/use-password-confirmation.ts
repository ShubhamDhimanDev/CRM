import { useHttp } from '@inertiajs/react';
import { useState } from 'react';
import { confirmation } from '@/routes/password';

type ConfirmationStatus = { confirmed: boolean };

export type PasswordConfirmationDialogState = {
    open: boolean;
    onCancel: () => void;
    onConfirmed: () => void;
};

/**
 * Runs an action that the server only allows after a recent password
 * confirmation (a settings section with `confirmsPassword`). When the
 * confirmation has expired, the action waits until the user confirms their
 * password in a dialog, so unsaved edits stay on the page instead of being
 * lost to the redirect to the confirm-password page.
 *
 * Render `<ConfirmPasswordDialog {...dialog} />` next to the form.
 */
export function usePasswordConfirmation(required: boolean) {
    const status = useHttp<Record<string, string>, ConfirmationStatus>({});
    const [pendingAction, setPendingAction] = useState<(() => void) | null>(
        null,
    );

    async function withConfirmedPassword(action: () => void) {
        if (!required) {
            action();

            return;
        }

        try {
            const response = await status.submit(confirmation());

            if (response?.confirmed) {
                action();

                return;
            }
        } catch {
            // The server still checks the confirmation on save.
            action();

            return;
        }

        setPendingAction(() => action);
    }

    const dialog: PasswordConfirmationDialogState = {
        open: pendingAction !== null,
        onCancel: () => setPendingAction(null),
        onConfirmed: () => {
            setPendingAction(null);
            pendingAction?.();
        },
    };

    return {
        withConfirmedPassword,
        checking: status.processing,
        dialog,
    };
}
