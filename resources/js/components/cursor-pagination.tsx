import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { CursorPaginated } from '@/types';

/** Newer and older links of a newest-first list; nothing for one page. */
export function CursorPagination({
    page,
    label,
}: {
    page: CursorPaginated<unknown>;
    /** For screen readers, such as "Pages of notifications". */
    label: string;
}) {
    if (!page.prev_page_url && !page.next_page_url) {
        return null;
    }

    return (
        <nav className="flex justify-end gap-2" aria-label={label}>
            {page.prev_page_url && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={page.prev_page_url}>Newer</Link>
                </Button>
            )}
            {page.next_page_url && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={page.next_page_url}>Older</Link>
                </Button>
            )}
        </nav>
    );
}
