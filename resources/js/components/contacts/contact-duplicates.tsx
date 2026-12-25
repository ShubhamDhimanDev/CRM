import { Link } from '@inertiajs/react';
import { show } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { show as merge } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactMergeController';
import { Button } from '@/components/ui/button';
import type { ContactDuplicate } from '@/types';

function matchLabel(matches: ContactDuplicate['matches']): string {
    if (matches.length > 1) {
        return 'Same email and phone number';
    }

    return matches[0] === 'email' ? 'Same email' : 'Same phone number';
}

/** The contacts that are probably the same person, on the contact page. */
export function ContactDuplicates({
    contactId,
    duplicates,
}: {
    contactId: number;
    duplicates: ContactDuplicate[];
}) {
    return (
        <section aria-labelledby="contact-duplicates" className="space-y-3">
            <h2 id="contact-duplicates" className="text-base font-medium">
                {duplicates.length === 1
                    ? 'Possible duplicate'
                    : 'Possible duplicates'}
            </h2>
            <ul
                className="divide-y rounded-md border"
                aria-labelledby="contact-duplicates"
            >
                {duplicates.map((duplicate) => (
                    <li
                        key={duplicate.id}
                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2 text-sm"
                    >
                        <div className="min-w-0">
                            <Link
                                href={show(duplicate.id)}
                                className="font-medium break-words underline-offset-4 hover:underline"
                            >
                                {duplicate.displayName}
                            </Link>
                            <p className="break-words text-muted-foreground">
                                {[
                                    matchLabel(duplicate.matches),
                                    duplicate.owner
                                        ? `Owner: ${duplicate.owner}`
                                        : 'No owner',
                                ].join(' · ')}
                            </p>
                        </div>
                        {duplicate.canMerge && (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={merge({
                                        contact: contactId,
                                        other: duplicate.id,
                                    })}
                                >
                                    Compare and merge
                                    <span className="sr-only">
                                        {' '}
                                        with {duplicate.displayName}
                                    </span>
                                </Link>
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
