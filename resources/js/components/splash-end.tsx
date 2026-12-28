import { useEffect } from 'react';

/** Takes the loading screen of the root view away once the page is there. */
export function SplashEnd() {
    useEffect(() => {
        const splash = document.getElementById('splash');

        if (!splash) {
            return;
        }

        // After the first paint, so that the page fades in and not a gap.
        const frame = requestAnimationFrame(() =>
            splash.classList.add('is-done'),
        );
        const timer = window.setTimeout(() => splash.remove(), 600);

        return () => {
            cancelAnimationFrame(frame);
            window.clearTimeout(timer);
        };
    }, []);

    return null;
}
