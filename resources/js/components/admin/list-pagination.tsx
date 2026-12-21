import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

/** Previous and next links of a paginated admin list; nothing for one page. */
export function ListPagination({
    page,
    label,
}: {
    page: Paginated<unknown>;
    /** For screen readers, such as "Pages of users". */
    label: string;
}) {
    if (page.last_page <= 1) {
        return null;
    }

    return (
        <nav
            className="flex items-center justify-between gap-4"
            aria-label={label}
        >
            <p className="text-sm text-muted-foreground">
                Page {page.current_page} of {page.last_page}
            </p>
            <div className="flex gap-2">
                {page.prev_page_url && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={page.prev_page_url} preserveScroll>
                            Previous
                        </Link>
                    </Button>
                )}
                {page.next_page_url && (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={page.next_page_url} preserveScroll>
                            Next
                        </Link>
                    </Button>
                )}
            </div>
        </nav>
    );
}
