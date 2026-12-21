/**
 * Installing the CRM as an app (TASK-0035): registers the service worker and
 * keeps the browser's install prompt until the user asks for it.
 */

/** Chrome and Edge only, so it is missing from TypeScript's own types. */
type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

export type InstallOption =
    /** The browser can install it now. */
    | 'prompt'
    /** Safari on iPhone and iPad: the user adds it from the share menu. */
    | 'share-menu'
    /** Already installed, or this browser cannot install apps. */
    | 'none';

let installPrompt: BeforeInstallPromptEvent | null = null;
const listeners = new Set<() => void>();

function setInstallPrompt(prompt: BeforeInstallPromptEvent | null) {
    installPrompt = prompt;
    listeners.forEach((listener) => listener());
}

export function runsAsApp(): boolean {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        ('standalone' in navigator && navigator.standalone === true)
    );
}

/** iPads present themselves as Macs, which have no touch screen. */
export function isAppleMobile(): boolean {
    return (
        /iPhone|iPad|iPod/.test(navigator.userAgent) ||
        (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1)
    );
}

export function subscribeToInstallOption(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export function currentInstallOption(): InstallOption {
    if (runsAsApp()) {
        return 'none';
    }

    if (installPrompt) {
        return 'prompt';
    }

    return isAppleMobile() ? 'share-menu' : 'none';
}

/** Shows the browser's own install question; it can be shown only once. */
export async function promptToInstall(): Promise<void> {
    const prompt = installPrompt;

    setInstallPrompt(null);
    await prompt?.prompt();
}

/** Call once, early: the browser offers its prompt soon after the page loads. */
export function initializeInstallableApp(): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        // Keeps the browser's own banner away; the app offers a button.
        event.preventDefault();
        setInstallPrompt(event as BeforeInstallPromptEvent);
    });
    window.addEventListener('appinstalled', () => setInstallPrompt(null));

    // Missing on old browsers and on plain-HTTP addresses.
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker
            .register('/sw.js', { updateViaCache: 'none' })
            // The CRM works without it.
            .catch(() => undefined);
    }
}
