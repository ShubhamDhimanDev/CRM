import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import {
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import {
    show as compare,
    store,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactMergeController';
import { MergeFieldChoice } from '@/components/contacts/merge-field-choice';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { defaultSide, mergeFields } from '@/lib/contact-merge';
import type { MergeField } from '@/lib/contact-merge';
import { cn } from '@/lib/utils';
import type { ContactMergePageProps, ContactMergeSide } from '@/types';

type Side = 0 | 1;

const keyOf = (field: MergeField) => `${field.group}.${field.name}`;

/** Every tag of both contacts, once. */
function allTags(contacts: ContactMergeSide[]) {
    const tags = contacts.flatMap((contact) => contact.tags);

    return [...new Map(tags.map((tag) => [tag.id, tag])).values()];
}

/** Two contacts side by side: which one stays, and whose values (TASK-0078). */
export default function ContactMerge({ contacts }: ContactMergePageProps) {
    const [keptSide, setKeptSide] = useState<Side>(0);
    // Only what the user chose, so the rest follows the contact that stays.
    const [choices, setChoices] = useState<Record<string, Side>>({});
    const form = useForm({});
    const errors = form.errors as Record<string, string>;
    const formElement = useRef<HTMLFormElement>(null);

    const kept = contacts[keptSide];
    const other = contacts[keptSide === 0 ? 1 : 0];
    const fields = mergeFields(contacts);
    const tags = allTags(contacts);
    const moves = other.moves.filter(({ count }) => count > 0);

    // Errors about a field without a choice, such as a name neither has.
    const choiceKeys = fields.filter(({ isSame }) => !isSame).map(keyOf);
    const otherErrors = Object.keys(errors)
        .filter((key) => key !== 'contact' && !choiceKeys.includes(key))
        .map((key) => errors[key]);

    const chosenSide = (field: MergeField): Side =>
        choices[keyOf(field)] ?? defaultSide(field, keptSide);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Contacts', href: index() },
            { title: contacts[0].displayName, href: show(contacts[0].id) },
            {
                title: 'Merge',
                href: compare({
                    contact: contacts[0].id,
                    other: contacts[1].id,
                }),
            },
        ],
    });

    useEffect(() => {
        if (Object.keys(errors).length > 0) {
            formElement.current
                ?.querySelector<HTMLElement>('[aria-invalid="true"]')
                ?.focus();
        }
    }, [errors]);

    function choose(field: MergeField, side: Side) {
        setChoices((current) => ({ ...current, [keyOf(field)]: side }));
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        // Every difference is sent, so what is shown is what is kept.
        const sidesOf = (group: MergeField['group']) =>
            Object.fromEntries(
                fields
                    .filter((field) => field.group === group && !field.isSame)
                    .map((field) => [
                        field.name,
                        chosenSide(field) === keptSide ? 'survivor' : 'merged',
                    ]),
            );

        form.transform(() => ({
            contact: other.id,
            fields: sidesOf('fields'),
            custom_fields: sidesOf('custom_fields'),
        }));
        form.submit(store(kept.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Merge contacts" />
            <form
                ref={formElement}
                onSubmit={submit}
                className="w-full max-w-5xl space-y-8 px-4 py-5 md:px-6"
            >
                <Heading
                    title="Merge contacts"
                    description="Two contacts become one. Choose which one stays and which values it gets."
                />

                <fieldset className="min-w-0 space-y-3">
                    <legend className="text-base font-medium">
                        Contact that stays
                    </legend>
                    <div className="grid grid-cols-2 gap-2 sm:gap-4">
                        {([0, 1] as const).map((side) => (
                            <label
                                key={side}
                                className={cn(
                                    'flex min-w-0 cursor-pointer items-start gap-2 rounded-xl border border-input bg-card px-3.5 py-2.5 text-sm has-focus-visible:ring-2 has-focus-visible:ring-ring',
                                    keptSide === side &&
                                        'border-primary bg-muted',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="merge-kept"
                                    className="mt-0.5 size-4 shrink-0 accent-primary"
                                    checked={keptSide === side}
                                    onChange={() => setKeptSide(side)}
                                    aria-invalid={
                                        errors.contact && keptSide === side
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.contact
                                            ? 'merge-contact-error'
                                            : undefined
                                    }
                                />
                                <span className="min-w-0">
                                    <span className="block font-medium break-words">
                                        {contacts[side].displayName}
                                    </span>
                                    <span className="block text-muted-foreground [&_time]:whitespace-normal">
                                        Added{' '}
                                        <ListCell
                                            type="date"
                                            value={contacts[side].createdAt}
                                        />
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    <InputError
                        id="merge-contact-error"
                        message={errors.contact}
                    />
                </fieldset>

                <section
                    aria-labelledby="merge-values"
                    className="min-w-0 space-y-4"
                >
                    <div>
                        <h2 id="merge-values" className="text-xl font-medium">
                            Values to keep
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            The other value stays in the audit log only.
                        </p>
                    </div>
                    {fields.map((field) => (
                        <MergeFieldChoice
                            key={keyOf(field)}
                            field={field}
                            keptSide={keptSide}
                            chosenSide={chosenSide(field)}
                            error={errors[keyOf(field)]}
                            onChoose={(side) => choose(field, side)}
                        />
                    ))}
                    {tags.length > 0 && (
                        <div className="space-y-2 text-sm">
                            <p className="font-medium">Tags</p>
                            <ListCell
                                type="multi"
                                value={tags.map(({ name, colour }) => ({
                                    label: name,
                                    colour,
                                }))}
                            />
                        </div>
                    )}
                </section>

                <section
                    aria-labelledby="merge-result"
                    className="space-y-3 panel p-4 text-sm"
                >
                    <h2 id="merge-result" className="text-xl font-medium">
                        What happens
                    </h2>
                    <div aria-live="polite" className="space-y-3">
                        {moves.length > 0 ? (
                            <>
                                <p>
                                    These move to the contact that stays,{' '}
                                    <strong className="font-medium break-words">
                                        {kept.displayName}
                                    </strong>
                                    :
                                </p>
                                <ul className="list-disc pl-5">
                                    {moves.map(({ label, count }) => (
                                        <li key={label}>
                                            {label}: {count}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        ) : (
                            <p>
                                The other contact has nothing that needs to
                                move.
                            </p>
                        )}
                    </div>
                    <p>
                        The other contact is removed, and links to it open the
                        one that stays. This cannot be undone.
                    </p>
                </section>

                {otherErrors.length > 0 && (
                    <div role="alert">
                        {otherErrors.map((message) => (
                            <InputError key={message} message={message} />
                        ))}
                    </div>
                )}

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing && <Spinner />}
                        Merge contacts
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={show(contacts[0].id)}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}
