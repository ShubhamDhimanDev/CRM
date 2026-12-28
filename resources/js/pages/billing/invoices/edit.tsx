import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    calculate,
    edit,
    index,
    show,
    update,
} from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import { DocumentDiscountTotals } from '@/components/documents/document-discount-totals';
import { DocumentLinesEditor } from '@/components/documents/document-lines-editor';
import { DocumentSaveBar } from '@/components/documents/document-save-bar';
import { DocumentTextField } from '@/components/documents/document-text-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useDocumentBuilder } from '@/hooks/use-document-builder';
import { fieldError } from '@/lib/form-errors';
import type { InvoiceEditPageProps } from '@/types';

/** The form of a draft invoice (DES-0011, TASK-0110). */
export default function InvoiceEdit(props: InvoiceEditPageProps) {
    // Another invoice starts afresh; saving this one keeps what is typed.
    return <InvoiceForm key={props.invoice.id} {...props} />;
}

function InvoiceForm({ invoice, tax, can }: InvoiceEditPageProps) {
    const builder = useDocumentBuilder({
        document: invoice,
        texts: { notes: invoice.notes ?? '' },
        seesCost: can.viewCost,
        calculation: { route: calculate(invoice.id) },
        saveRoute: update(invoice.id),
        savedLines: (props) => (props as InvoiceEditPageProps).invoice.lines,
    });
    const { errors } = builder;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Invoices', href: index() },
            { title: 'Draft', href: show(invoice.id) },
            { title: 'Edit', href: edit(invoice.id) },
        ],
    });

    return (
        <>
            <Head title="Edit invoice draft" />
            <form
                ref={builder.formElement}
                onSubmit={builder.save}
                autoComplete="off"
                className="w-full max-w-5xl space-y-6 px-4 pt-5 md:px-6"
            >
                <Heading
                    title="Invoice draft"
                    description={`For ${invoice.contact.displayName}, ${invoice.deal.title}`}
                />

                {invoice.needsReview && (
                    <p className="panel p-3 text-sm">
                        <span className="font-medium">
                            The CRM made this draft and could not be sure that
                            it is right.
                        </span>{' '}
                        Check the lines and the total. Saving marks it as
                        reviewed.
                    </p>
                )}

                <DocumentLinesEditor
                    builder={builder}
                    currency={invoice.currency}
                    tax={tax}
                    pricesIncludeTax={invoice.pricesIncludeTax}
                    canSearchCatalogue={can.searchCatalogue}
                />

                <DocumentDiscountTotals
                    builder={builder}
                    labelContext="whole invoice"
                    currency={invoice.currency}
                    taxLabel={tax.label}
                />

                <div className="panel p-5 md:p-6">
                    <DocumentTextField
                        id="invoice-notes"
                        label="Notes"
                        description="Optional; prints on the invoice."
                        error={fieldError(errors, 'notes')}
                        value={builder.values.texts.notes}
                        onChange={(notes) => builder.changeTexts({ notes })}
                    />
                </div>

                <DocumentSaveBar
                    builder={builder}
                    currency={invoice.currency}
                    error={fieldError(errors, 'invoice')}
                >
                    <Button variant="outline" asChild>
                        <Link href={show(invoice.id)}>
                            {can.issue ? 'Review and issue' : 'View invoice'}
                        </Link>
                    </Button>
                </DocumentSaveBar>
            </form>
        </>
    );
}
