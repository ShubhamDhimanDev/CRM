/** What the CRM cannot reach when a contact is erased (DES-0013). */
export function ErasureOutside({ contactId }: { contactId: number }) {
    return (
        <section aria-labelledby="erasure-outside" className="space-y-3">
            <h2 id="erasure-outside" className="text-base font-medium">
                Still to do outside the CRM
            </h2>
            <ul className="list-disc space-y-1 pl-5 text-sm">
                <li>Delete emails with this person in your mailboxes.</li>
                <li>
                    Ask your payment provider, your ad platform and your email
                    provider to delete what they hold.
                </li>
                <li>Delete exported lists and downloaded documents.</li>
                <li>
                    Write down the number of this contact, {contactId}, outside
                    the CRM. Backups still hold the data until they are
                    replaced: after restoring one, erase the contact again.
                </li>
            </ul>
        </section>
    );
}
