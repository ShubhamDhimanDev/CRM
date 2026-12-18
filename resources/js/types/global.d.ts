import type { Auth } from '@/types/auth';
import type { Brand, Navigation } from '@/types/platform';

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
            /** Signed-in pages only (TASK-0018). */
            navigation?: Navigation;
            /** Enabled module keys; signed-in pages only. */
            modules?: string[];
            [key: string]: unknown;
        };
    }
}
