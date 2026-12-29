import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    destroy,
    show,
    store,
    update,
} from '@/actions/App/Modules/Reporting/Http/Controllers/AdSpendController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { MoneyField } from '@/components/money-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useLoaded } from '@/hooks/use-loaded';
import { controlProps } from '@/lib/form-errors';
import { editableAmount } from '@/lib/money';
import type { AdSpendEntry, ListOption } from '@/types';

type Props = {
    channels: ListOption[];
    /** Campaigns as recent leads name them. */
    campaigns: string[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Adds ad spend, or changes an entry. */
export function AdSpendDialog({
    entry,
    channels,
    campaigns,
    onClose,
    onReturnFocus,
}: Props & {
    /** The entry to change; leave out to add one. */
    entry?: AdSpendEntry;
}) {
    const [isDeleting, setIsDeleting] = useState(false);
    const form = useForm({
        first_day: entry?.first_day ?? '',
        last_day: entry?.last_day ?? '',
        channel: entry?.channel ?? channels[0]?.value ?? '',
        campaign: entry?.campaign ?? '',
        amount: editableAmount(entry?.amount ?? null),
        note: entry?.note ?? '',
    });
    const { data, setData, errors } = form;

    if (entry && isDeleting) {
        return (
            <DeleteAdSpendDialog
                entry={entry}
                onClose={onClose}
                onReturnFocus={onReturnFocus}
            />
        );
    }

    return (
        <FormDialog
            title={entry ? 'Edit ad spend' : 'Add ad spend'}
            description="The amount is spread evenly over the days, so a month can be entered at once."
            submitLabel={entry ? 'Save' : 'Add ad spend'}
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(entry ? update(entry.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="spend-first-day"
                    label="First day"
                    error={errors.first_day}
                >
                    <Input
                        {...controlProps('spend-first-day', errors.first_day)}
                        type="date"
                        value={data.first_day}
                        onChange={(event) =>
                            setData('first_day', event.target.value)
                        }
                        required
                    />
                </FormField>
                <FormField
                    id="spend-last-day"
                    label="Last day"
                    error={errors.last_day}
                >
                    <Input
                        {...controlProps('spend-last-day', errors.last_day)}
                        type="date"
                        min={data.first_day}
                        value={data.last_day}
                        onChange={(event) =>
                            setData('last_day', event.target.value)
                        }
                        required
                    />
                </FormField>
                <SelectField
                    id="spend-channel"
                    label="Channel"
                    options={channelsWith(channels, data.channel)}
                    value={data.channel}
                    onChange={(channel) => setData('channel', channel ?? '')}
                    error={errors.channel}
                />
                <MoneyField
                    id="spend-amount"
                    label="Amount"
                    value={data.amount}
                    error={errors.amount}
                    required
                    onChange={(value) => setData('amount', value)}
                />
                <FormField
                    id="spend-campaign"
                    label="Campaign"
                    description="Use the name your leads come in with, so that they are counted together. Leave it empty for the whole channel."
                    error={errors.campaign}
                    className="sm:col-span-2"
                >
                    <Input
                        {...controlProps('spend-campaign', errors.campaign)}
                        list="spend-campaigns"
                        value={data.campaign}
                        onChange={(event) =>
                            setData('campaign', event.target.value)
                        }
                        maxLength={255}
                    />
                    <datalist id="spend-campaigns">
                        {campaigns.map((campaign) => (
                            <option key={campaign} value={campaign} />
                        ))}
                    </datalist>
                </FormField>
                <FormField
                    id="spend-note"
                    label="Note"
                    error={errors.note}
                    className="sm:col-span-2"
                >
                    <Input
                        {...controlProps('spend-note', errors.note)}
                        value={data.note}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                        maxLength={500}
                    />
                </FormField>
            </div>
            {entry && (
                <Button
                    type="button"
                    variant="link"
                    className="h-auto justify-self-start p-0 text-destructive"
                    onClick={() => setIsDeleting(true)}
                >
                    Delete this entry
                </Button>
            )}
        </FormDialog>
    );
}

/** Loads the entry first, as the list has only the columns on screen. */
export function EditAdSpendDialog({ id, ...props }: Props & { id: number }) {
    const { data, hasFailed, load } = useLoaded<AdSpendEntry>(show(id));

    if (data) {
        return <AdSpendDialog entry={data} {...props} />;
    }

    return (
        <Dialog open onOpenChange={(isOpen) => !isOpen && props.onClose()}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    props.onReturnFocus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>Edit ad spend</DialogTitle>
                    <DialogDescription role="status">
                        {hasFailed
                            ? 'This entry could not be loaded.'
                            : 'Loading the entry…'}
                    </DialogDescription>
                </DialogHeader>
                {hasFailed ? (
                    <Button
                        variant="outline"
                        className="justify-self-start"
                        onClick={load}
                    >
                        Try again
                    </Button>
                ) : (
                    <Spinner />
                )}
            </DialogContent>
        </Dialog>
    );
}

function DeleteAdSpendDialog({
    entry,
    onClose,
    onReturnFocus,
}: Pick<Props, 'onClose' | 'onReturnFocus'> & { entry: AdSpendEntry }) {
    const form = useForm({});

    return (
        <FormDialog
            title="Delete this ad spend?"
            description="The reports no longer count it. This cannot be undone."
            submitLabel="Delete"
            isDestructive
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(destroy(entry.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}

/** An entry can have a channel that was removed since. */
function channelsWith(channels: ListOption[], current: string): ListOption[] {
    return current === '' || channels.some(({ value }) => value === current)
        ? channels
        : [...channels, { value: current, label: current }];
}
