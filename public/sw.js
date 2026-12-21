/*
 * The service worker of the CRM (TASK-0035). It does two things: it shows a
 * plain page when a page is opened without a connection, and it shows push
 * notifications (sent from TASK-0036 on).
 *
 * It never stores pages, API answers or anything else with CRM records: the
 * only file it keeps is the offline page. Change the number in OFFLINE_CACHE
 * when offline.html changes.
 */

const CACHE_PREFIX = 'crm-offline-';
const OFFLINE_CACHE = `${CACHE_PREFIX}1`;
const OFFLINE_PAGE = '/offline.html';
const HOME = '/dashboard';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(OFFLINE_CACHE)
            .then((cache) =>
                cache.add(new Request(OFFLINE_PAGE, { cache: 'reload' })),
            )
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((names) =>
                Promise.all(
                    names
                        .filter(
                            (name) =>
                                name.startsWith(CACHE_PREFIX) &&
                                name !== OFFLINE_CACHE,
                        )
                        .map((name) => caches.delete(name)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

// Only opening a page is handled; every other request goes its normal way.
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate' || event.request.method !== 'GET') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(async () => {
            const offlinePage = await caches.match(OFFLINE_PAGE);

            return offlinePage ?? Response.error();
        }),
    );
});

/** The payload `{title, body, url, tag}` (DES-0008), or an empty object. */
function payloadOf(event) {
    try {
        return event.data?.json() ?? {};
    } catch {
        return {};
    }
}

/**
 * An address inside this install. Links are stored with the address the
 * server knows itself by, so only the path counts, never another site.
 */
function localAddress(url) {
    try {
        const { pathname, search, hash } = new URL(
            url || HOME,
            self.location.origin,
        );

        return new URL(`${self.location.origin}${pathname}${search}${hash}`)
            .href;
    } catch {
        return new URL(HOME, self.location.origin).href;
    }
}

// Browsers require a visible notification for every push message.
self.addEventListener('push', (event) => {
    const { title, body, url, tag } = payloadOf(event);

    event.waitUntil(
        self.registration.showNotification(title || 'New notification', {
            body: body || '',
            tag: tag || undefined,
            data: { url: localAddress(url) },
        }),
    );
});

// A window that shows something else is left alone: it may hold unsaved work.
self.addEventListener('notificationclick', (event) => {
    const address = event.notification.data?.url ?? localAddress();

    event.notification.close();
    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((windows) => {
                const open = windows.find(({ url }) => url === address);

                return open ? open.focus() : self.clients.openWindow(address);
            }),
    );
});
