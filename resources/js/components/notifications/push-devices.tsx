import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy,
    store,
} from '@/actions/App/Modules/Notifications/Http/Controllers/PushSubscriptionController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    currentEndpointHash,
    pushSupport,
    subscribeToPush,
    unsubscribeFromPush,
    type PushSupport,
} from '@/lib/push-device';
import type { PushDevice } from '@/types';

const explanations: Record<Exclude<PushSupport, 'supported'>, string> = {
    'install-first':
        'On iPhone and iPad, add the CRM to your home screen first, then open it from there and turn push on.',
    blocked:
        'Notifications are blocked for this site. Allow them in your browser’s site settings, then reload this page.',
    unsupported: 'This browser cannot show push notifications.',
};

const dateFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

type ThisDevice = { support: PushSupport; endpointHash: string | null };

type Props = {
    /** The install's public push key. */
    pushKey: string;
    devices: PushDevice[];
};

/** Turns push on or off for this browser and lists the user's devices. */
export function PushDevices({ pushKey, devices }: Props) {
    const [thisDevice, setThisDevice] = useState<ThisDevice | null>(null);
    const [isBusy, setIsBusy] = useState(false);

    useEffect(() => {
        let isCurrent = true;

        void currentEndpointHash()
            .catch(() => null)
            .then((endpointHash) => {
                if (isCurrent) {
                    setThisDevice({ support: pushSupport(), endpointHash });
                }
            });

        return () => {
            isCurrent = false;
        };
    }, [devices]);

    const isThisDevice = ({ endpointHash }: PushDevice) =>
        endpointHash === thisDevice?.endpointHash;
    const isOnHere = devices.some(isThisDevice);
    const support = thisDevice?.support;

    async function turnOn() {
        setIsBusy(true);

        try {
            const subscription = await subscribeToPush(pushKey);

            if (subscription === null) {
                toast.error('Your browser did not allow notifications.');
                setThisDevice({ support: pushSupport(), endpointHash: null });
                setIsBusy(false);

                return;
            }

            router.post(store(), subscription, {
                preserveScroll: true,
                onError: (errors) => {
                    void unsubscribeFromPush();
                    toast.error(
                        Object.values(errors)[0] ??
                            'Push notifications could not be turned on.',
                    );
                },
                onFinish: () => setIsBusy(false),
            });
        } catch {
            toast.error(
                'Your browser could not turn on push notifications. Try again later.',
            );
            setIsBusy(false);
        }
    }

    async function turnOff(device: PushDevice) {
        setIsBusy(true);

        if (isThisDevice(device)) {
            await unsubscribeFromPush();
        }

        router.delete(destroy(device.id), {
            preserveScroll: true,
            onFinish: () => setIsBusy(false),
        });
    }

    return (
        <section className="space-y-3" aria-labelledby="push-devices">
            <h2 id="push-devices" className="text-sm font-medium">
                Push devices
            </h2>

            {support && support !== 'supported' && (
                <p className="text-sm text-muted-foreground">
                    {explanations[support]}
                </p>
            )}

            {support === 'supported' && !isOnHere && (
                <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border p-4">
                    <p className="min-w-0 flex-1 basis-60 text-sm text-muted-foreground">
                        Get alerts on this device, even when the CRM is closed.
                        Signing out turns them off again.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={isBusy}
                        onClick={() => void turnOn()}
                    >
                        {isBusy && <Spinner />}
                        Turn on for this device
                    </Button>
                </div>
            )}

            {devices.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {devices.map((device) => (
                        <li
                            key={device.id}
                            className="flex flex-wrap items-center justify-between gap-4 p-4 text-sm"
                        >
                            <div className="min-w-0 space-y-1">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    {device.label}
                                    {isThisDevice(device) && (
                                        <Badge variant="secondary">
                                            This device
                                        </Badge>
                                    )}
                                </p>
                                <p className="text-muted-foreground">
                                    {device.lastUsedAt
                                        ? `Last alert ${dateFormat.format(new Date(device.lastUsedAt))}`
                                        : 'No alerts yet'}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={isBusy}
                                aria-label={`Turn off push for ${device.label}`}
                                onClick={() => void turnOff(device)}
                            >
                                Turn off
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
