import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    calculate,
    edit,
    index,
    show,
    update,
} from '@/actions/App/Modules/Quotes/Http/Controllers/QuoteController';
import { FormField } from '@/components/admin/form-field';
import { DocumentDiscountTotals } from '@/components/documents/document-discount-totals';
import { DocumentLinesEditor } from '@/components/documents/document-lines-editor';
import { DocumentSaveBar } from '@/components/documents/document-save-bar';
import { DocumentTextField } from '@/components/documents/document-text-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useDocumentBuilder } from '@/hooks/use-document-builder';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { QuoteEditPageProps } from '@/types';

/** The builder of a draft quote (DES-0009 "Quotes", TASK-0100). */
export default function QuoteEdit(props: QuoteEditPageProps) {
    // Another quote starts afresh; saving this one keeps what is typed.
    return <QuoteBuilder key={props.quote.id} {...props} />;
}

function QuoteBuilder({ quote, tax, can }: QuoteEditPageProps) {
    const builder = useDocumentBuilder({
        document: quote,
        texts: {
            title: quote.title ?? '',
            intro: quote.intro ?? '',
            terms: quote.terms ?? '',
        },
        seesCost: can.viewCost,
        calculation: { route: calculate(), data: { quote_id: quote.id } },
        saveRoute: update(quote.id),
        savedLines: (props) => (props as QuoteEditPageProps).quote.lines,
    });
    const { changeTexts, errors } = builder;
    const { texts } = builder.values;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Quotes', href: index() },
            { title: quote.number, href: show(quote.id) },
            { title: 'Edit', href: edit(quote.id) },
        ],
    });

    return (
        <>
            <Head title={`Edit ${quote.number}`} />
            <form
                ref={builder.formElement}
                onSubmit={builder.save}
                autoComplete="off"
                className="w-full max-w-5xl space-y-6 px-4 pt-5 md:px-6"
            >
                <Heading
                    title={`Quote ${quote.number}`}
                    description={`Draft for ${quote.contact.displayName}`}
                />

                <div className="space-y-4 panel p-5 md:p-6">
                    <FormField
                        id="quote-title"
                        label="Title"
                        description="Optional; what the quote is for."
                        error={fieldError(errors, 'title')}
                    >
                        <Input
                            {...controlProps(
                                'quote-title',
                                fieldError(errors, 'title'),
                            )}
                            maxLength={255}
                            value={texts.title}
                            onChange={(event) =>
                                changeTexts({ title: event.target.value })
                            }
                        />
                    </FormField>
                    <DocumentTextField
                        id="quote-intro"
                        label="Introduction"
                        description="Prints above the lines."
                        error={fieldError(errors, 'intro')}
                        value={texts.intro}
                        onChange={(intro) => changeTexts({ intro })}
                    />
                </div>

                <DocumentLinesEditor
                    builder={builder}
                    currency={quote.currency}
                    tax={tax}
                    pricesIncludeTax={quote.pricesIncludeTax}
                    canSearchCatalogue={can.searchCatalogue}
                    showsStock
                />

                <DocumentDiscountTotals
                    builder={builder}
                    labelContext="whole quote"
                    currency={quote.currency}
                    taxLabel={tax.label}
                />

                <div className="panel p-5 md:p-6">
                    <DocumentTextField
                        id="quote-terms"
                        label="Terms"
                        description="Prints below the totals."
                        error={fieldError(errors, 'terms')}
                        value={texts.terms}
                        onChange={(terms) => changeTexts({ terms })}
                    />
                </div>

                <DocumentSaveBar
                    builder={builder}
                    currency={quote.currency}
                    error={fieldError(errors, 'quote')}
                >
                    <Button variant="outline" asChild>
                        <Link href={show(quote.id)}>
                            {can.send ? 'Review and send' : 'View quote'}
                        </Link>
                    </Button>
                </DocumentSaveBar>
            </form>
        </>
    );
}
