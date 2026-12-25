import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    store,
    update,
} from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import { FormField } from '@/components/admin/form-field';
import { CopyText } from '@/components/copy-text';
import InputError from '@/components/input-error';
import {
    ProviderFields,
    startingValues,
} from '@/components/integrations/provider-fields';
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
import type { IntegrationConnection, IntegrationProvider } from '@/types';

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
    const form = useForm({
        provider: provider.key,
        label: connection?.label ?? provider.label,
        ...startingValues(
            provider.fields,
            (key) =>
                connection?.settings.find((setting) => setting.key === key)
                    ?.value,
        ),
    });

    const formError =
        fieldError(form.errors, 'provider') ??
        fieldError(form.errors, 'connection');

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

                    {provider.setupSteps.length > 0 && (
                        <section
                            className="space-y-3"
                            aria-labelledby="connection-steps"
                        >
                            <h3
                                id="connection-steps"
                                className="text-sm font-medium"
                            >
                                What to do
                            </h3>
                            <ol className="list-decimal space-y-2 pl-5 text-sm break-words">
                                {provider.setupSteps.map((step) => (
                                    <li key={step}>{step}</li>
                                ))}
                            </ol>
                            {provider.webhookUrl && (
                                <CopyText
                                    label="Webhook address"
                                    description={`${provider.label} tells the CRM here what happened.`}
                                    text={provider.webhookUrl}
                                />
                            )}
                        </section>
                    )}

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

                    <ProviderFields
                        fields={provider.fields}
                        values={{
                            settings: form.data.settings,
                            credentials: form.data.credentials,
                        }}
                        errors={form.errors}
                        isSecretSet={(key) =>
                            connection?.credentials.some(
                                (secret) => secret.key === key && secret.isSet,
                            ) ?? false
                        }
                        onChange={(values) =>
                            form.setData((data) => ({ ...data, ...values }))
                        }
                    />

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
