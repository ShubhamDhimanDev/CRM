import { router } from '@inertiajs/react';
import { useEffect } from 'react';

const QUESTION = 'Leave this page? Your unsaved changes will be lost.';

/**
 * Asks before the user leaves a page with unsaved changes: through a link,
 * with the browser's back button, or by closing or reloading the tab.
 *
 * @param savePath Where the page saves; that visit is never asked about
 */
export function useUnsavedChanges(hasChanges: boolean, savePath: string): void {
    useEffect(() => {
        if (!hasChanges) {
            return;
        }

        const stopVisits = router.on('before', ({ detail: { visit } }) => {
            const staysHere =
                visit.prefetch ||
                visit.async ||
                visit.only.length > 0 ||
                // The page that shows the record can have the same address.
                (visit.method !== 'get' && visit.url.pathname === savePath);

            return staysHere || window.confirm(QUESTION);
        });

        const stopUnload = (event: BeforeUnloadEvent) => event.preventDefault();

        // Inertia only hears of back and forward when they are over. A browser
        // without the Navigation API goes back without the question.
        const navigation = (window as { navigation?: EventTarget }).navigation;
        const stopHistory = (event: Event) => {
            if (
                'navigationType' in event &&
                event.navigationType === 'traverse' &&
                event.cancelable &&
                !window.confirm(QUESTION)
            ) {
                event.preventDefault();
            }
        };

        window.addEventListener('beforeunload', stopUnload);
        navigation?.addEventListener('navigate', stopHistory);

        return () => {
            stopVisits();
            window.removeEventListener('beforeunload', stopUnload);
            navigation?.removeEventListener('navigate', stopHistory);
        };
    }, [hasChanges, savePath]);
}
