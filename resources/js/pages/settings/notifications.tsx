import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Notifications/Http/Controllers/NotificationPreferenceController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PushDevices } from '@/components/notifications/push-devices';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { errorWithin } from '@/lib/form-errors';
import { edit as editProfile } from '@/routes/profile';
import type {
    Auth,
    ChannelChoice,
    NotificationPreferenceGroup,
    PreferenceChannel,
    PushDevice,
} from '@/types';

const channelLabels: Record<PreferenceChannel, string> = {
    mail: 'Email',
    push: 'Push',
    sms: 'SMS',
};

type Props = {
    groups: NotificationPreferenceGroup[];
    /** Null while this install has no push keys. */
    pushKey: string | null;
    pushDevices: PushDevice[];
};

export default function NotificationPreferences({
    groups,
    pushKey,
    pushDevices,
}: Props) {
    const types = groups.flatMap((group) => group.types);
    const choices = types.flatMap((type) =>
        type.channels
            .filter(({ configurable }) => configurable)
            .map(({ channel, enabled }) => ({
                type: type.key,
                channel,
                enabled,
            })),
    );
    const { auth } = usePage<{ auth: Auth }>().props;
    const needsPhone =
        auth.user.phone === null &&
        types.some(({ channels }) =>
            channels.some(({ channel }) => channel === 'sms'),
        );
    const form = useForm({ preferences: choices });
    const hasUnavailablePush = types.some(({ channels }) =>
        channels.some(
            ({ channel, available }) => channel === 'push' && !available,
        ),
    );

    function isOn(type: string, choice: ChannelChoice): boolean {
        return (
            form.data.preferences.find(
                (preference) =>
                    preference.type === type &&
                    preference.channel === choice.channel,
            )?.enabled ?? choice.enabled
        );
    }

    function set(type: string, channel: PreferenceChannel, enabled: boolean) {
        form.setData(
            'preferences',
            form.data.preferences.map((preference) =>
                preference.type === type && preference.channel === channel
                    ? { ...preference, enabled }
                    : preference,
            ),
        );
    }

    return (
        <>
            <Head title="Notification preferences" />

            <form
                className="space-y-8"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(update(), { preserveScroll: true });
                }}
            >
                <Heading
                    variant="small"
                    title="Notification preferences"
                    description="Choose what you also get by email, push or SMS. Notifications always appear in the app."
                />

                {pushKey !== null && pushDevices.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Push reaches you once you turn it on for a device,
                        below.
                    </p>
                )}

                {hasUnavailablePush && (
                    <p className="text-sm text-muted-foreground">
                        Push notifications are not available yet. Your choices
                        are kept for when they are.
                    </p>
                )}

                {needsPhone && (
                    <p className="text-sm text-muted-foreground">
                        SMS reach you once you{' '}
                        <Link
                            href={editProfile()}
                            className="text-foreground underline underline-offset-4"
                        >
                            add your phone number to your profile
                        </Link>
                        .
                    </p>
                )}

                {groups.length === 0 && (
                    <p className="panel-empty p-6 text-center text-sm text-muted-foreground">
                        There is nothing to choose yet.
                    </p>
                )}

                {groups.map((group) => (
                    <section
                        key={group.module}
                        className="space-y-3"
                        aria-labelledby={`notifications-${group.module}`}
                    >
                        <h3
                            id={`notifications-${group.module}`}
                            className="text-sm font-medium"
                        >
                            {group.label}
                        </h3>
                        <ul className="divide-y panel">
                            {group.types.map((type) => (
                                <li key={type.key} className="page-header p-4">
                                    <div className="min-w-0 flex-1 basis-60 space-y-1 text-sm">
                                        <p className="font-medium">
                                            {type.label}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {type.description}
                                        </p>
                                    </div>
                                    <div className="flex gap-6">
                                        {type.channels.map((choice) => (
                                            <label
                                                key={choice.channel}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <Switch
                                                    aria-label={`${channelLabels[choice.channel]} for ${type.label}${choice.mandatory ? ', always on' : ''}`}
                                                    checked={isOn(
                                                        type.key,
                                                        choice,
                                                    )}
                                                    disabled={
                                                        !choice.configurable
                                                    }
                                                    onCheckedChange={(
                                                        enabled,
                                                    ) =>
                                                        set(
                                                            type.key,
                                                            choice.channel,
                                                            enabled,
                                                        )
                                                    }
                                                />
                                                {channelLabels[choice.channel]}
                                                {choice.mandatory &&
                                                    ' (always on)'}
                                            </label>
                                        ))}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}

                <InputError
                    role="alert"
                    message={errorWithin(form.errors, 'preferences')}
                />

                {choices.length > 0 && (
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        Save
                    </Button>
                )}
            </form>

            {pushKey !== null && (
                <PushDevices pushKey={pushKey} devices={pushDevices} />
            )}
        </>
    );
}

NotificationPreferences.layout = {
    breadcrumbs: [{ title: 'Notification preferences', href: edit() }],
};
