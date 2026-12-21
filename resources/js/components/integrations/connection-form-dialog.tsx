import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    store,
    update,
} from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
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
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    IntegrationConnection,
    IntegrationProvider,
    ProviderField,
} from '@/types';

type Props = {
    provider: IntegrationProvider;
    /** The connection to change; leave out to connect the provider. */
    connection?: IntegrationConnection;
    onClose: () => void;
    /**
     * Moves the keyboard focus back after closing. The dialog has no Radix
     * trigger of its own, so without this the focus would be lost.
     */
    onReturnFocus: () => void;
};

/**
 * Connects a provider or changes its connection. The fields come from the
 * provider's definition. Mount it only while it is open, so typed secrets
 * are dropped with it when it closes; stored secrets are never sent here.
 */
export function ConnectionFormDialog({
    provider,
    connection,
    onClose,
    onReturnFocus,
}: Props) {
    const secretFields = provider.fields.filter((field) => field.secret);
    const settingFields = provider.fields.filter((field) => !field.secret);

    const form = useForm({
        provider: provider.key,
        label: connection?.label ?? provider.label,
        settings: Object.fromEntries(
            settingFields.map((field) => [
                field.key,
                connection?.settings.find(({ key }) => key === field.key)
                    ?.value ?? '',
            ]),
        ) as Record<string, string>,
        credentials: Object.fromEntries(
            secretFields.map((field) => [field.key, '']),
        ) as Record<string, string>,
    });

    const formError =
        fieldError(form.errors, 'provider') ??
        fieldError(form.errors, 'connection');

    function isSecretSet(field: ProviderField): boolean {
        return (
            connection?.credentials.some(
                ({ key, isSet }) => key === field.key && isSet,
            ) ?? false
        );
    }

    function describe(field: ProviderField): string | undefined {
        const keeps = isSecretSet(field)
            ? 'Set. Leave empty to keep the current value.'
            : null;

        return (
            [field.required ? null : 'Optional.', field.help, keeps]
                .filter(Boolean)
                .join(' ') || undefined
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(connection ? update(connection.id) : store(), {
            preserveScroll: true,
            onSuccess: onClose,
        });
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
                    onSubmit={submit}
                    className="grid gap-6"
                    autoComplete="off"
                >
                    <DialogHeader>
                        <DialogTitle>
                            {connection
                                ? `Edit ${connection.label}`
                                : `Connect ${provider.label}`}
                        </DialogTitle>
                        <DialogDescription>
                            {provider.description}
                        </DialogDescription>
                    </DialogHeader>

                    <FormField
                        id="connection-label"
                        label="Name"
                        error={form.errors.label}
                        description="How this connection is shown in the admin panel."
                    >
                        <Input
                            {...controlProps(
                                'connection-label',
                                form.errors.label,
                            )}
                            value={form.data.label}
                            onChange={(event) =>
                                form.setData('label', event.target.value)
                            }
                            maxLength={100}
                            required
                        />
                    </FormField>

                    {settingFields.map((field) => {
                        const id = `connection-setting-${field.key}`;
                        const error = fieldError(
                            form.errors,
                            `settings.${field.key}`,
                        );

                        return (
                            <FormField
                                key={field.key}
                                id={id}
                                label={field.label}
                                error={error}
                                description={describe(field)}
                            >
                                <Input
                                    {...controlProps(id, error)}
                                    value={form.data.settings[field.key]}
                                    onChange={(event) =>
                                        form.setData('settings', {
                                            ...form.data.settings,
                                            [field.key]: event.target.value,
                                        })
                                    }
                                    required={field.required}
                                />
                            </FormField>
                        );
                    })}

                    {secretFields.map((field) => {
                        const id = `connection-secret-${field.key}`;
                        const error = fieldError(
                            form.errors,
                            `credentials.${field.key}`,
                        );

                        return (
                            <FormField
                                key={field.key}
                                id={id}
                                label={field.label}
                                error={error}
                                description={describe(field)}
                            >
                                <PasswordInput
                                    {...controlProps(id, error)}
                                    value={form.data.credentials[field.key]}
                                    onChange={(event) =>
                                        form.setData('credentials', {
                                            ...form.data.credentials,
                                            [field.key]: event.target.value,
                                        })
                                    }
                                    autoComplete="new-password"
                                    spellCheck={false}
                                    required={
                                        field.required &&
                                        (!connection ||
                                            connection.needsCredentials)
                                    }
                                />
                            </FormField>
                        );
                    })}

                    <InputError role="alert" message={formError} />

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {connection ? 'Save' : 'Connect'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
