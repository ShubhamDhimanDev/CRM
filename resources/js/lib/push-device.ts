/**
 * Push notifications on the device the user is on (TASK-0036). The browser
 * keeps the subscription; the server keeps a copy to send to it.
 */
import { isAppleMobile, runsAsApp } from '@/lib/install-app';

export type PushSupport =
    /** It can be turned on here. */
    | 'supported'
    /** iPhone and iPad: only once the CRM is on the home screen. */
    | 'install-first'
    /** The user or an administrator blocked notifications for this site. */
    | 'blocked'
    /** An old browser, or a plain-HTTP address. */
    | 'unsupported';

export type PushSubscriptionData = {
    endpoint: string;
    keys: { p256dh: string; auth: string };
};

export function pushSupport(): PushSupport {
    if (isAppleMobile() && !runsAsApp()) {
        return 'install-first';
    }

    if (
        !('serviceWorker' in navigator) ||
        !('PushManager' in window) ||
        !('Notification' in window)
    ) {
        return 'unsupported';
    }

    return Notification.permission === 'denied' ? 'blocked' : 'supported';
}

async function currentSubscription(): Promise<PushSubscription | null> {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return null;
    }

    const registration = await navigator.serviceWorker.getRegistration();

    return (await registration?.pushManager.getSubscription()) ?? null;
}

function decodeKey(key: string): Uint8Array<ArrayBuffer> {
    const binary = atob(key.replaceAll('-', '+').replaceAll('_', '/'));

    return Uint8Array.from(binary, (character) => character.charCodeAt(0));
}

/** SHA-256 of this browser's endpoint, as the server stores it, or null. */
export async function currentEndpointHash(): Promise<string | null> {
    const subscription = await currentSubscription();

    if (!subscription) {
        return null;
    }

    const digest = await crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(subscription.endpoint),
    );

    return [...new Uint8Array(digest)]
        .map((byte) => byte.toString(16).padStart(2, '0'))
        .join('');
}

/**
 * Asks for permission and subscribes this browser. Call it from a click:
 * browsers show the question only then. Null when the user says no.
 */
export async function subscribeToPush(
    publicKey: string,
): Promise<PushSubscriptionData | null> {
    if ((await Notification.requestPermission()) !== 'granted') {
        return null;
    }

    await navigator.serviceWorker.register('/sw.js', {
        updateViaCache: 'none',
    });

    const { pushManager } = await navigator.serviceWorker.ready;

    // One left from another user or older keys cannot be used again.
    await (await pushManager.getSubscription())?.unsubscribe();

    const { endpoint, keys } = (
        await pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: decodeKey(publicKey),
        })
    ).toJSON();

    if (!endpoint || !keys?.p256dh || !keys.auth) {
        throw new Error('The browser returned an incomplete subscription.');
    }

    return { endpoint, keys: { p256dh: keys.p256dh, auth: keys.auth } };
}

/**
 * Stops push in this browser, also when the user signs out: the next person
 * must not see their messages. The server drops its copy when told, or when
 * the push service reports the device gone.
 */
export async function unsubscribeFromPush(): Promise<void> {
    try {
        await (await currentSubscription())?.unsubscribe();
    } catch {
        // Nothing to undo; the server's copy decides what is sent.
    }
}
