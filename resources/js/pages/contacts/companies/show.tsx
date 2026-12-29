import { Head, setLayoutProps, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    destroy,
    index,
    show,
} from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { FormDialog } from '@/components/admin/form-dialog';
import { CompanyAssets } from '@/components/contacts/company-assets';
import { CompanyContacts } from '@/components/contacts/company-contacts';
import { CompanyFormDialog } from '@/components/contacts/company-form-dialog';
import { CompanyHoldNotice } from '@/components/contacts/company-hold-notice';
import { CompanyTerms } from '@/components/contacts/company-terms';
import { CustomFieldValues } from '@/components/custom-fields/custom-field-values';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import {
    Detail,
    RecordColumn,
    RecordColumns,
    Section,
} from '@/components/record-details';
import { RecordPanels } from '@/components/record-panels/record-panels';
import { Button } from '@/components/ui/button';
import { addressLines } from '@/lib/contact-merge';
import { errorWithin } from '@/lib/form-errors';
import type { CompanyDetails, CompanyShowPageProps } from '@/types';

export default function CompanyShow({
    company,
    contacts,
    assets,
    assetLabels,
    panels,
    customFieldLayout,
    assetFieldLayout,
    can,
}: CompanyShowPageProps) {
    const [dialog, setDialog] = useState<'edit' | 'delete' | null>(null);
    const editButton = useRef<HTMLButtonElement>(null);
    const deleteButton = useRef<HTMLButtonElement>(null);
    const deleteForm = useForm({});

    setLayoutProps({
        breadcrumbs: [
            { title: 'Companies', href: index() },
            { title: company.name, href: show(company.id) },
        ],
    });

    return (
        <>
            <Head title={company.name} />
            <div className="w-full max-w-[110rem] space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title={company.name}
                        description={
                            company.owner
                                ? `Owner: ${company.owner.name}`
                                : 'No owner'
                        }
                    />
                    <div className="flex flex-wrap gap-2">
                        {can.update && (
                            <Button
                                ref={editButton}
                                variant="outline"
                                size="sm"
                                onClick={() => setDialog('edit')}
                            >
                                <Pencil aria-hidden="true" />
                                Edit
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                ref={deleteButton}
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    deleteForm.clearErrors();
                                    setDialog('delete');
                                }}
                            >
                                <Trash2 aria-hidden="true" />
                                Delete
                            </Button>
                        )}
                    </div>
                </div>

                {company.terms.isOnHold && (
                    <CompanyHoldNotice reason={company.terms.holdReason} />
                )}

                <RecordColumns>
                    <RecordColumn>
                        <CompanyFacts company={company} />
                        {customFieldLayout.length > 0 && (
                            <CustomFieldValues
                                fields={customFieldLayout}
                                values={company.customFields}
                            />
                        )}
                        <CompanyAssets
                            companyId={company.id}
                            assets={assets}
                            labels={assetLabels}
                            fieldLayout={assetFieldLayout}
                            canUpdate={can.update}
                        />
                        <CompanyContacts
                            company={company}
                            contacts={contacts}
                        />
                    </RecordColumn>
                    <RecordColumn>
                        <CompanyTerms
                            company={company}
                            canChange={can.setTerms}
                        />
                        <RecordPanels panels={panels} />
                    </RecordColumn>
                </RecordColumns>
            </div>

            {dialog === 'edit' && (
                <CompanyFormDialog
                    company={company}
                    customFieldLayout={customFieldLayout}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}

            {dialog === 'delete' && (
                <FormDialog
                    title={`Delete ${company.name}?`}
                    description={`The company and its ${assetLabels.plural.toLowerCase()} disappear from lists and searches. Invoices issued to it do not change.`}
                    submitLabel="Delete company"
                    isDestructive
                    isProcessing={deleteForm.processing}
                    error={errorWithin(deleteForm.errors, 'company')}
                    onSubmit={() =>
                        deleteForm.submit(destroy(company.id), {
                            preserveScroll: true,
                        })
                    }
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => deleteButton.current?.focus()}
                />
            )}
        </>
    );
}

const linkClasses = 'underline-offset-4 hover:underline';

function CompanyFacts({ company }: { company: CompanyDetails }) {
    const address = addressLines(company);

    return (
        <Section id="company-details" title="Details">
            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                <Detail label="Business number">
                    <ListCell type="text" value={company.businessNumber} />
                </Detail>
                <Detail label="Email">
                    {company.email ? (
                        <a
                            href={`mailto:${company.email}`}
                            className={linkClasses}
                        >
                            {company.email}
                        </a>
                    ) : (
                        <ListCell type="text" value={null} />
                    )}
                </Detail>
                <Detail label="Phone">
                    {company.phone ? (
                        <a
                            href={`tel:${company.phone.replaceAll(/[^\d+]/g, '')}`}
                            className={linkClasses}
                        >
                            {company.phone}
                        </a>
                    ) : (
                        <ListCell type="text" value={null} />
                    )}
                </Detail>
                <Detail label="Address">
                    {address.length > 0 ? (
                        <address className="not-italic">
                            {address.map((line) => (
                                <span key={line} className="block">
                                    {line}
                                </span>
                            ))}
                        </address>
                    ) : (
                        <ListCell type="text" value={null} />
                    )}
                </Detail>
                <Detail label="Team">
                    <ListCell type="text" value={company.team?.name ?? null} />
                </Detail>
                <Detail label="Added">
                    <ListCell type="date" value={company.createdAt} />
                </Detail>
                <Detail label="Tags">
                    <ListCell
                        type="multi"
                        value={company.tags.map(({ name, colour }) => ({
                            label: name,
                            colour,
                        }))}
                    />
                </Detail>
            </dl>
        </Section>
    );
}
