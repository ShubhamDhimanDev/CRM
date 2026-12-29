import { FileText } from 'lucide-react';
import type { ReactNode } from 'react';
import { TotalRow } from '@/components/documents/document-totals';
import { Button } from '@/components/ui/button';
import type { BusinessContact, CustomerDocument, LabelledText } from '@/types';

/** The parts of the pages customers open from a link: quotes and invoices. */

/** Where the document stands, or what just happened with it. */
export function CustomerNotice({
    title,
    icon,
    children,
}: {
    title: string;
    icon?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="space-y-1 panel p-4">
            <p className="flex items-center gap-2 font-medium">
                {icon}
                <span className="min-w-0 break-words">{title}</span>
            </p>
            {children && <div className="text-sm break-words">{children}</div>}
        </div>
    );
}

export function CustomerDocumentHeader({
    heading,
    title,
    customerName,
    pdfUrl,
}: {
    heading: string;
    title: string | null;
    customerName: string | null;
    /** Null when there is no PDF. */
    pdfUrl: string | null;
}) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4">
            <div className="min-w-0 space-y-1">
                <h1 className="text-display text-4xl break-words">{heading}</h1>
                {title && <p className="text-lg break-words">{title}</p>}
                {customerName && (
                    <p className="break-words text-muted-foreground">
                        For {customerName}
                    </p>
                )}
            </div>
            {pdfUrl && (
                <Button variant="outline" asChild>
                    <a href={pdfUrl} target="_blank" rel="noreferrer">
                        <FileText aria-hidden />
                        Open PDF
                        <span className="sr-only"> (opens in a new tab)</span>
                    </a>
                </Button>
            )}
        </div>
    );
}

export function LabelledTexts({ items }: { items: LabelledText[] }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <dl className="grid gap-4 text-sm sm:grid-cols-2">
            {items.map(({ label, value }, index) => (
                <div key={index} className="min-w-0">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="break-words whitespace-pre-line">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

export function CustomerText({
    id,
    title,
    text,
}: {
    id: string;
    title: string;
    text: string;
}) {
    return (
        <section aria-labelledby={id} className="space-y-2">
            <h2 id={id} className="font-medium">
                {title}
            </h2>
            <p className="text-sm break-words whitespace-pre-line text-muted-foreground">
                {text}
            </p>
        </section>
    );
}

/** The lines and totals as the customer reads them. */
export function CustomerDocumentLines({
    document,
    children,
}: {
    document: CustomerDocument;
    /** More rows below the total. */
    children?: ReactNode;
}) {
    const { totals, taxes, pricesIncludeTax } = document;

    return (
        <>
            <section
                aria-labelledby="customer-document-lines"
                className="space-y-3"
            >
                <h2 id="customer-document-lines" className="font-medium">
                    What is included
                </h2>
                <ul className="divide-y panel">
                    {document.lines.map((line, index) => (
                        <li
                            key={index}
                            className="flex flex-wrap items-start justify-between gap-x-6 gap-y-2 p-3 text-sm sm:flex-nowrap"
                        >
                            <div className="min-w-0 basis-full space-y-1 sm:basis-auto">
                                <p className="font-medium break-words whitespace-pre-line">
                                    {line.description}
                                </p>
                                <p className="break-words text-muted-foreground">
                                    {line.quantity} × {line.unitPrice}
                                    {` · Tax ${line.tax}`}
                                    {line.sku && ` · ${line.sku}`}
                                </p>
                            </div>
                            <div className="ml-auto shrink-0 text-right tabular-nums">
                                <p className="font-medium">{line.amount}</p>
                                {line.discount && (
                                    <p className="text-muted-foreground">
                                        {line.promotion ?? 'Discount'}{' '}
                                        {line.discount}
                                    </p>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-label="Totals" className="sm:ml-auto sm:max-w-xs">
                <dl className="space-y-2 text-sm tabular-nums">
                    <TotalRow label="Subtotal">{totals.subtotal}</TotalRow>
                    {totals.discount && (
                        <TotalRow
                            label={
                                totals.promotion
                                    ? `Discount (${totals.promotion})`
                                    : 'Discount'
                            }
                        >
                            {totals.discount}
                        </TotalRow>
                    )}
                    {totals.net && (
                        <TotalRow label="Total without tax">
                            {totals.net}
                        </TotalRow>
                    )}
                    {!pricesIncludeTax &&
                        taxes.map((tax) => (
                            <TotalRow key={tax.label} label={tax.label}>
                                {tax.amount}
                            </TotalRow>
                        ))}
                    <TotalRow label="Total" isStrong>
                        {totals.total}
                    </TotalRow>
                    {pricesIncludeTax &&
                        taxes.map((tax) => (
                            <TotalRow
                                key={tax.label}
                                label={`Includes ${tax.label}`}
                            >
                                {tax.amount}
                            </TotalRow>
                        ))}
                    {children}
                </dl>
            </section>
        </>
    );
}

/** How the customer reaches the business. */
export function CustomerContact({ contact }: { contact: BusinessContact }) {
    if (!contact.phone && !contact.email) {
        return null;
    }

    return (
        <p className="border-t pt-6 text-sm text-muted-foreground">
            Questions? Contact us
            {contact.phone && (
                <>
                    {' '}
                    on{' '}
                    <a
                        href={`tel:${contact.phone.replace(/[^+\d]/g, '')}`}
                        className="whitespace-nowrap text-foreground underline underline-offset-4"
                    >
                        {contact.phone}
                    </a>
                </>
            )}
            {contact.phone && contact.email && ' or'}
            {contact.email && (
                <>
                    {' '}
                    at{' '}
                    <a
                        href={`mailto:${contact.email}`}
                        className="break-all text-foreground underline underline-offset-4"
                    >
                        {contact.email}
                    </a>
                </>
            )}
            .
        </p>
    );
}
