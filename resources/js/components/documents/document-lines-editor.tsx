import { Plus } from 'lucide-react';
import { useState } from 'react';
import { flushSync } from 'react-dom';
import { CatalogueItemSearch } from '@/components/documents/catalogue-item-search';
import { lineFieldId } from '@/components/documents/document-line-card';
import { DocumentLineList } from '@/components/documents/document-line-list';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { DocumentBuilder } from '@/hooks/use-document-builder';
import { freeLine, itemLine } from '@/lib/document-builder';
import type { DocumentLineValues } from '@/lib/document-builder';
import { fieldError } from '@/lib/form-errors';
import type { DocumentTaxChoices } from '@/types';

const ADD_LINE_ID = 'add-free-line';

const focusElement = (id: string) => document.getElementById(id)?.focus();

type Props = {
    builder: DocumentBuilder;
    currency: string;
    tax: DocumentTaxChoices;
    pricesIncludeTax: boolean;
    canSearchCatalogue: boolean;
    /** Whether lines say how many of their item are on hand. */
    showsStock?: boolean;
};

/** The lines of a draft quote or invoice, with the ways to add one. */
export function DocumentLinesEditor({
    builder,
    currency,
    tax,
    pricesIncludeTax,
    canSearchCatalogue,
    showsStock = false,
}: Props) {
    const [announcement, setAnnouncement] = useState('');
    const { calculation, changeLines, errors, seesCost } = builder;
    const { lines } = builder.values;

    function addLine(line: DocumentLineValues) {
        flushSync(() => changeLines([...lines, line]));
    }

    function removeLine(line: DocumentLineValues) {
        const position = lines.indexOf(line);
        const rest = lines.filter(({ key }) => key !== line.key);
        const next = rest.at(Math.min(position, rest.length - 1));

        flushSync(() => {
            changeLines(rest);
            setAnnouncement(`Line ${position + 1} removed.`);
        });
        // The button that had the focus is gone.
        focusElement(next ? lineFieldId(next.key, 'remove') : ADD_LINE_ID);
    }

    return (
        <section aria-labelledby="document-lines" className="space-y-4">
            <div>
                <h2 id="document-lines" className="text-xl font-medium">
                    Lines
                </h2>
                <p className="text-sm text-muted-foreground">
                    {pricesIncludeTax
                        ? `Prices include ${tax.label}.`
                        : `Prices are without ${tax.label}.`}
                    {seesCost && ` Cost prices are without ${tax.label}.`}
                </p>
            </div>

            {lines.length === 0 ? (
                <p className="panel-empty p-6 text-center text-sm text-muted-foreground">
                    There are no lines yet.
                </p>
            ) : (
                <DocumentLineList
                    lines={lines}
                    showsStock={showsStock}
                    lineTotals={calculation.lineTotals}
                    currency={currency}
                    tax={tax}
                    isUpdating={calculation.status === 'updating'}
                    seesCost={seesCost}
                    errors={errors}
                    onChange={builder.changeLine}
                    onReorder={changeLines}
                    onRemove={removeLine}
                />
            )}

            <InputError role="alert" message={fieldError(errors, 'lines')} />

            <div className="space-y-4 panel p-3 sm:p-4">
                {canSearchCatalogue && (
                    <CatalogueItemSearch
                        onPick={(item) => {
                            addLine(itemLine(item, tax));
                            setAnnouncement(
                                `${item.name} added as line ${lines.length + 1}.`,
                            );
                        }}
                    />
                )}
                <Button
                    id={ADD_LINE_ID}
                    type="button"
                    variant="outline"
                    onClick={() => {
                        const line = freeLine(tax);

                        addLine(line);
                        focusElement(lineFieldId(line.key, 'description'));
                    }}
                >
                    <Plus aria-hidden="true" />
                    Add a line by hand
                </Button>
            </div>
            <p role="status" className="sr-only">
                {announcement}
            </p>
        </section>
    );
}
