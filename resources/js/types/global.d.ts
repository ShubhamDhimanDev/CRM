import type { Auth } from '@/types/auth';
import type { Brand, InstallCurrency, Navigation } from '@/types/platform';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            /** Every page, guests included (TASK-0022). */
            brand: Brand;
            auth: Auth;
            sidebarOpen: boolean;
            /** The customer portal, on the pages behind a public link only. */
            portalUrl?: string | null;
            /** Whether AI can draft answers; on pages with a composer only (DES-0045). */
            canDraftReplies?: boolean;
            /** Signed-in pages only (TASK-0018). */
            navigation?: Navigation;
            /** Enabled module keys; signed-in pages only. */
            modules?: string[];
            /** Signed-in pages only; null until the install has one. */
            currency?: InstallCurrency | null;
            /** Signed-in pages only (DES-0008). */
            notifications?: { unreadCount: number };
            [key: string]: unknown;
        };
    }
}
