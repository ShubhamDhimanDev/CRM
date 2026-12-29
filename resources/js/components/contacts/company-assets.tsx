import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    archive,
    store,
    unarchive,
    update,
} from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyAssetController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RowActions } from '@/components/admin/row-actions';
import { CustomFieldInputs } from '@/components/custom-fields/custom-field-inputs';
import { CustomFieldValue } from '@/components/custom-fields/custom-field-values';
import { Section } from '@/components/record-details';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { controlProps } from '@/lib/form-errors';
import type {
    CompanyAsset,
    CompanyAssetLabels,
    CustomFieldFormValue,
    CustomFieldLayoutItem,
} from '@/types';

type Props = {
    companyId: number;
    assets: CompanyAsset[];
    labels: CompanyAssetLabels;
    fieldLayout: CustomFieldLayoutItem[];
    canUpdate: boolean;
};

/** What a company owns, such as its vehicles; those in use come first. */
export function CompanyAssets(props: Props) {
    const { assets, labels, canUpdate } = props;
    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);

    return (
        <Section id="company-assets" title={labels.plural}>
            {assets.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No {labels.plural.toLowerCase()} yet.
                </p>
            ) : (
                <ul className="divide-y panel" aria-label={labels.plural}>
                    {assets.map((asset) => (
                        <AssetRow key={asset.id} {...props} asset={asset} />
                    ))}
                </ul>
            )}
            {canUpdate && (
                <Button
                    ref={addButton}
                    variant="outline"
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add {labels.singular.toLowerCase()}
                </Button>
            )}
            {isAdding && (
                <AssetDialog
                    {...props}
                    asset={null}
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </Section>
    );
}

function isFilled(value: CustomFieldFormValue | undefined): boolean {
    return (
        value !== undefined &&
        value !== null &&
        value !== '' &&
        !(Array.isArray(value) && value.length === 0)
    );
}

function AssetRow({ asset, ...props }: Props & { asset: CompanyAsset }) {
    const { companyId, fieldLayout, canUpdate } = props;
    const [isEditing, setIsEditing] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const form = useForm({});
    const target = { company: companyId, asset: asset.id };
    const facts = fieldLayout.filter(({ key }) =>
        isFilled(asset.customFields[key]),
    );

    return (
        <li className="flex items-start justify-between gap-2 px-3 py-2 text-sm">
            <div className="min-w-0 space-y-1">
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 break-words">
                    <span className="font-medium">{asset.identifier}</span>
                    {asset.name && <span>{asset.name}</span>}
                    {asset.isArchived && (
                        <Badge variant="outline">Out of use</Badge>
                    )}
                </p>
                {facts.length > 0 && (
                    <dl className="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                        {facts.map((field) => (
                            <div key={field.key} className="flex gap-1">
                                <dt>{field.label}:</dt>
                                <dd className="break-words">
                                    <CustomFieldValue
                                        field={field}
                                        value={asset.customFields[field.key]}
                                    />
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
                {asset.notes && (
                    <p className="break-words whitespace-pre-line text-muted-foreground">
                        {asset.notes}
                    </p>
                )}
            </div>
            {canUpdate && (
                <RowActions
                    label={`Actions for ${asset.identifier}`}
                    triggerRef={menuButton}
                    actions={[
                        { label: 'Edit', onSelect: () => setIsEditing(true) },
                        {
                            label: asset.isArchived
                                ? 'Take back into use'
                                : 'Take out of use',
                            onSelect: () =>
                                form.submit(
                                    asset.isArchived
                                        ? unarchive(target)
                                        : archive(target),
                                    { preserveScroll: true },
                                ),
                        },
                    ]}
                />
            )}
            {isEditing && (
                <AssetDialog
                    {...props}
                    asset={asset}
                    onClose={() => setIsEditing(false)}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}
        </li>
    );
}

function AssetDialog({
    companyId,
    labels,
    fieldLayout,
    asset,
    onClose,
    onReturnFocus,
}: Props & {
    /** Null to add one. */
    asset: CompanyAsset | null;
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const singular = labels.singular.toLowerCase();
    const form = useForm({
        identifier: asset?.identifier ?? '',
        name: asset?.name ?? '',
        notes: asset?.notes ?? '',
        custom_fields: asset?.customFields ?? {},
    });

    return (
        <FormDialog
            title={asset ? `Edit ${asset.identifier}` : `Add ${singular}`}
            description={`Deals of the company can say which ${labels.plural.toLowerCase()} they are about.`}
            submitLabel={asset ? 'Save' : 'Add'}
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(
                    asset
                        ? update({ company: companyId, asset: asset.id })
                        : store(companyId),
                    { preserveScroll: true, onSuccess: onClose },
                )
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="asset-identifier"
                    label={labels.identifier}
                    error={form.errors.identifier}
                >
                    <Input
                        {...controlProps(
                            'asset-identifier',
                            form.errors.identifier,
                        )}
                        value={form.data.identifier}
                        maxLength={50}
                        required
                        onChange={(event) =>
                            form.setData('identifier', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    id="asset-name"
                    label="Name (optional)"
                    error={form.errors.name}
                >
                    <Input
                        {...controlProps('asset-name', form.errors.name)}
                        value={form.data.name}
                        maxLength={150}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </FormField>
            </div>
            <CustomFieldInputs
                fields={fieldLayout}
                values={form.data.custom_fields}
                errors={form.errors}
                onChange={(values) => form.setData('custom_fields', values)}
            />
            <FormField
                id="asset-notes"
                label="Notes (optional)"
                error={form.errors.notes}
            >
                <Textarea
                    {...controlProps('asset-notes', form.errors.notes)}
                    value={form.data.notes}
                    maxLength={1000}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                />
            </FormField>
        </FormDialog>
    );
}
