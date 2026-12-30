import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { send } from '@/actions/App/Modules/Communications/Http/Controllers/Admin/EmailCampaignController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { Input } from '@/components/ui/input';
import { customers, sendingTime } from '@/lib/campaigns';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { MessageChannel } from '@/types';

type Props = {
    campaign: { id: number; name: string };
    channel: MessageChannel;
    /** How many SMS the text with sample values takes; 1 for an email. */
    parts: number;
    recipients: number;
    emailsPerHour: number;
    timezone: string;
    onClose: () => void;
    onReturnFocus: () => void;
};

const WHEN = [
    { value: 'now', label: 'Now' },
    { value: 'later', label: 'At a later time' },
];

/** The last question before a campaign goes out. */
export function SendCampaignDialog({
    campaign,
    channel,
    parts,
    recipients,
    emailsPerHour,
    timezone,
    onClose,
    onReturnFocus,
}: Props) {
    const [when, setWhen] = useState('now');
    const form = useForm({ scheduled_at: '' });

    function submit() {
        form.transform((data) => ({
            scheduled_at: when === 'later' ? data.scheduled_at : null,
        }));
        form.submit(send(campaign.id), { onSuccess: onClose });
    }

    return (
        <FormDialog
            title={`Send ${campaign.name}?`}
            description={
                channel === 'email'
                    ? `${customers(recipients)} will get this email. It takes ${sendingTime(recipients, emailsPerHour)}. You can pause it, but emails that went out cannot be taken back.`
                    : `${customers(recipients)} will get this SMS. Your provider charges about ${(recipients * parts).toLocaleString()} SMS. They only go out between 9:00 and 20:00, and take ${sendingTime(recipients, emailsPerHour)}. You can pause it, but SMS that went out cannot be taken back.`
            }
            submitLabel={when === 'now' ? 'Send now' : 'Schedule'}
            isProcessing={form.processing}
            error={fieldError(form.errors, 'campaign')}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <SelectField
                id="send-when"
                label="When"
                options={WHEN}
                value={when}
                onChange={(value) => setWhen(value ?? 'now')}
            />
            {when === 'later' && (
                <FormField
                    id="scheduled_at"
                    label="Date and time"
                    description={`Time in ${timezone}. Who gets it is decided then.`}
                    error={form.errors.scheduled_at}
                >
                    <Input
                        {...controlProps(
                            'scheduled_at',
                            form.errors.scheduled_at,
                        )}
                        type="datetime-local"
                        value={form.data.scheduled_at}
                        onChange={(event) =>
                            form.setData('scheduled_at', event.target.value)
                        }
                        required
                    />
                </FormField>
            )}
        </FormDialog>
    );
}
