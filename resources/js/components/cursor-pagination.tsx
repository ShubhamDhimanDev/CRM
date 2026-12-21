import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { CursorPaginated } from '@/types';

/** Links to the pages before and after this one; nothing for one page. */
export function CursorPagination({
    page,
    label,
    newerLabel = 'Newer',
    olderLabel = 'Older',
}: {
    page: CursorPaginated<unknown>;
    /** For screen readers, such as "Pages of notifications". */
    label: string;
    /** Change these when the list is not sorted newest first. */
    newerLabel?: string;
    olderLabel?: string;
}) {
    if (!page.prev_page_url && !page.next_page_url) {
        return null;
    }

    return (
        <nav className="flex justify-end gap-2" aria-label={label}>
            {page.prev_page_url && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={page.prev_page_url}>{newerLabel}</Link>
                </Button>
            )}
            {page.next_page_url && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={page.next_page_url}>{olderLabel}</Link>
                </Button>
            )}
        </nav>
    );
}
