import { Link, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import { show } from '@/actions/App/Modules/Contacts/Http/Controllers/CompanyController';
import { updateAssets } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { FormDialog } from '@/components/admin/form-dialog';
import { CompanyHoldNotice } from '@/components/contacts/company-hold-notice';
import { ListCell } from '@/components/data-table/list-cell';
import { OptionChecklist } from '@/components/option-checklist';
import { Detail } from '@/components/record-details';
import { Button } from '@/components/ui/button';
import { errorWithin } from '@/lib/form-errors';
import type { CompanyAssetLabels } from '@/types';

type DealAsset = { id: number; identifier: string; name: string | null };

export type DealCompanyPanelProps = {
    dealId: number;
    /** Null when the contact no longer works for one. */
    company: {
        id: number;
        name: string;
        isOnHold: boolean;
        holdReason: string | null;
        canView: boolean;
    } | null;
    assetLabels: CompanyAssetLabels;
    /** Those the deal is about. */
    assets: DealAsset[];
    /** The others of the company that are in use. */
    choices: DealAsset[];
    canUpdate: boolean;
};

/** The company of a deal and which of its vehicles the deal is about. */
export function DealCompanyPanel(props: DealCompanyPanelProps) {
    const { company, assetLabels, assets, choices, canUpdate } = props;
    const [isChoosing, setIsChoosing] = useState(false);
    const chooseButton = useRef<HTMLButtonElement>(null);

    return (
        <div className="@container space-y-4">
            {company?.isOnHold && (
                <CompanyHoldNotice reason={company.holdReason} />
            )}
            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                <Detail label="Name">
                    {company?.canView ? (
                        <Link
                            href={show(company.id)}
                            className="font-medium underline-offset-4 hover:underline"
                        >
                            {company.name}
                        </Link>
                    ) : (
                        <ListCell type="text" value={company?.name ?? null} />
                    )}
                </Detail>
                <Detail label={assetLabels.plural}>
                    {assets.length > 0 ? (
                        <ul>
                            {assets.map((asset) => (
                                <li key={asset.id}>{nameOf(asset)}</li>
                            ))}
                        </ul>
                    ) : (
                        <ListCell type="text" value={null} />
                    )}
                </Detail>
            </dl>
            {canUpdate && assets.length + choices.length > 0 && (
                <Button
                    ref={chooseButton}
                    variant="outline"
                    size="sm"
                    onClick={() => setIsChoosing(true)}
                >
                    <Pencil aria-hidden="true" />
                    Choose {assetLabels.plural.toLowerCase()}
                </Button>
            )}
            {isChoosing && (
                <AssetsDialog
                    {...props}
                    onClose={() => setIsChoosing(false)}
                    onReturnFocus={() => chooseButton.current?.focus()}
                />
            )}
        </div>
    );
}

function nameOf({ identifier, name }: DealAsset): string {
    return name ? `${identifier}, ${name}` : identifier;
}

function AssetsDialog({
    dealId,
    assetLabels,
    assets,
    choices,
    onClose,
    onReturnFocus,
}: DealCompanyPanelProps & {
    onClose: () => void;
    onReturnFocus: () => void;
}) {
    const form = useForm({ asset_ids: assets.map(({ id }) => id) });
    const plural = assetLabels.plural.toLowerCase();

    return (
        <FormDialog
            title={`Choose ${plural}`}
            description="They are named on the invoice. An invoice that was already issued does not change."
            submitLabel="Save"
            isProcessing={form.processing}
            error={
                errorWithin(form.errors, 'asset_ids') ??
                errorWithin(form.errors, 'deal')
            }
            onSubmit={() =>
                form.submit(updateAssets(dealId), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <OptionChecklist
                label={assetLabels.plural}
                options={[...assets, ...choices].map((asset) => ({
                    value: String(asset.id),
                    label: nameOf(asset),
                }))}
                value={form.data.asset_ids.map(String)}
                onChange={(ids) => form.setData('asset_ids', ids.map(Number))}
            />
        </FormDialog>
    );
}
