import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/** Where the user is, in the top bar. A phone shows only the page itself. */
export function Breadcrumbs({
    breadcrumbs,
}: {
    breadcrumbs: BreadcrumbItemType[];
}) {
    if (breadcrumbs.length === 0) {
        return null;
    }

    return (
        <Breadcrumb>
            <BreadcrumbList className="flex-nowrap text-topbar-muted">
                {breadcrumbs.map((item, index) => {
                    const isLast = index === breadcrumbs.length - 1;
                    // A tablet has room for the page and the one above it.
                    const isFarUp = index < breadcrumbs.length - 2;

                    return (
                        <Fragment key={index}>
                            <BreadcrumbItem
                                className={cn(
                                    'min-w-0',
                                    !isLast && 'max-w-48 max-md:hidden',
                                    isFarUp && 'max-lg:hidden',
                                )}
                            >
                                {isLast ? (
                                    <BreadcrumbPage className="truncate text-topbar-foreground">
                                        {item.title}
                                    </BreadcrumbPage>
                                ) : (
                                    <BreadcrumbLink
                                        asChild
                                        className="hover:text-topbar-foreground"
                                    >
                                        <Link
                                            href={item.href}
                                            className="truncate"
                                        >
                                            {item.title}
                                        </Link>
                                    </BreadcrumbLink>
                                )}
                            </BreadcrumbItem>
                            {!isLast && (
                                <BreadcrumbSeparator
                                    className={
                                        isFarUp
                                            ? 'max-lg:hidden'
                                            : 'max-md:hidden'
                                    }
                                />
                            )}
                        </Fragment>
                    );
                })}
            </BreadcrumbList>
        </Breadcrumb>
    );
}
