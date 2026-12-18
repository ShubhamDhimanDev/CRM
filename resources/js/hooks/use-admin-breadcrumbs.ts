import { setLayoutProps } from '@inertiajs/react';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem } from '@/types';

/**
 * Sets the app layout breadcrumbs of an admin page: "Admin" followed by the
 * page itself.
 */
export function useAdminBreadcrumbs(
    title: string,
    href: BreadcrumbItem['href'],
): void {
    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title, href },
        ],
    });
}
