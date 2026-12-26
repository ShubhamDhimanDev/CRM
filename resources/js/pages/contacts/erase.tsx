import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import {
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import {
    destroy,
    show as erase,
} from '@/actions/App/Modules/Contacts/Http/Controllers/ContactErasureController';
import { ErasureOutside } from '@/components/contacts/erasure-outside';
import { ErasureRecords } from '@/components/contacts/erasure-records';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useFocusInvalid } from '@/hooks/use-focus-invalid';
import type { ContactErasePageProps } from '@/types';

/** Erases the personal data of a contact for good (TASK-0152). */
export default function ContactErase({
    contact,
    refusals,
    erased,
    kept,
    duplicates,
}: ContactErasePageProps) {
    const form = useForm({ name: '' });
    const formElement = useRef<HTMLFormElement>(null);
    const contactError = (form.errors as Record<string, string>).contact;

    useFocusInvalid(formElement, form.processing);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Contacts', href: index() },
            { title: contact.displayName, href: show(contact.id) },
            { title: 'Erase personal data', href: erase(contact.id) },
        ],
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(destroy(contact.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Erase personal data" />
            <div className="mx-auto w-full max-w-4xl space-y-8 px-4 py-6">
                <Heading
                    title="Erase personal data"
                    description={`Everything about ${contact.displayName} is removed for good. This cannot be undone.`}
                />

                {duplicates.length > 0 && (
                    <section
                        aria-labelledby="erase-duplicates"
                        className="space-y-3 rounded-lg border p-4 text-sm"
                    >
                        <h2
                            id="erase-duplicates"
                            className="text-base font-medium"
                        >
                            Probably the same person
                        </h2>
                        <p>
                            These contacts are not erased with this one. Merge
                            them first, or erase them too.
                        </p>
                        <ul className="list-disc space-y-1 pl-5">
                            {duplicates.map((duplicate) => (
                                <li key={duplicate.id} className="break-words">
                                    <Link
                                        href={show(duplicate.id)}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {duplicate.displayName}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section
                    aria-labelledby="erase-removed"
                    className="space-y-3 text-sm"
                >
                    <h2 id="erase-removed" className="text-base font-medium">
                        What is erased
                    </h2>
                    <ul className="list-disc space-y-1 pl-5">
                        <li>
                            Name, email, phone, address, tags and custom fields
                        </li>
                        {erased.map(({ label, count }) => (
                            <li key={label}>
                                {label}: {count}
                            </li>
                        ))}
                    </ul>
                    <p className="text-muted-foreground">
                        Numbers, dates and amounts stay where reports need them,
                        without the person.
                    </p>
                </section>

                {kept.length > 0 && (
                    <section
                        aria-labelledby="erase-kept"
                        className="space-y-3 text-sm"
                    >
                        <h2 id="erase-kept" className="text-base font-medium">
                            What stays
                        </h2>
                        <p className="text-muted-foreground">
                            These documents and their payments keep the name of
                            the customer, because records of sales have to be
                            kept.
                        </p>
                        <ErasureRecords records={kept} />
                    </section>
                )}

                <ErasureOutside contactId={contact.id} />

                {refusals.length > 0 ? (
                    <section
                        aria-labelledby="erase-open"
                        className="space-y-3 rounded-lg border border-destructive p-4 text-sm"
                    >
                        <h2 id="erase-open" className="text-base font-medium">
                            Finish this first
                        </h2>
                        <ErasureRecords records={refusals} />
                    </section>
                ) : (
                    <form
                        ref={formElement}
                        onSubmit={submit}
                        className="space-y-4"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="erase-name" className="block">
                                Type{' '}
                                <strong className="break-words">
                                    {contact.displayName}
                                </strong>{' '}
                                to confirm
                            </Label>
                            <Input
                                id="erase-name"
                                className="max-w-md"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                autoComplete="off"
                                required
                                aria-invalid={
                                    form.errors.name ? true : undefined
                                }
                                aria-describedby={
                                    form.errors.name
                                        ? 'erase-name-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="erase-name-error"
                                message={form.errors.name}
                            />
                        </div>
                        <InputError message={contactError} />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                Erase for good
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={show(contact.id)}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </>
    );
}
