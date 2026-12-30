import { Deferred, Link, useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import { index as connectionsIndex } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { SyncChoices } from '@/components/accounting/sync-choices';
import { SyncOverview } from '@/components/accounting/sync-overview';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps } from '@/lib/form-errors';
import type {
    AccountingChoices,
    AccountingConnection,
    AccountingOverview,
    AccountingSyncValues,
    AccountingTaxRate,
    ListOption,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<AccountingSyncValues> & {
    /** Null while no accounting system is connected. */
    connection: AccountingConnection | null;
    isRunning: boolean;
    /** Today in the time zone of the business, `Y-m-d`. */
    today: string;
    methods: ListOption[];
    rates: AccountingTaxRate[];
    overview: AccountingOverview | null;
    /** Asked from the accounting system after the page opened. */
    choices?: AccountingChoices | null;
};

/** Sending invoices to the accounting system (DES-0035). */
export default function AccountingSyncSettings({
    section,
    connection,
    ...props
}: Props) {
    useAdminBreadcrumbs(
        section.label,
        edit({ module: section.module, section: section.slug }),
    );

    return (
        <>
            <SettingsPageHeader section={section} />
            {connection === null ? (
                <EmptyState
                    title="No accounting system is connected"
                    description="Connect Xero first. Then choose here which accounts and tax rates to use."
                >
                    <Button asChild>
                        <Link href={connectionsIndex()}>Go to connections</Link>
                    </Button>
                </EmptyState>
            ) : (
                <SyncForm
                    // Another organisation has other accounts: start again.
                    key={connection.organisationId}
                    section={section}
                    connection={connection}
                    {...props}
                />
            )}
        </>
    );
}

function SyncForm({
    section,
    values,
    connection,
    isRunning,
    today,
    methods,
    rates,
    overview,
    choices,
}: Props & { connection: AccountingConnection }) {
    const { system, organisation, organisationId } = connection;
    const isOther =
        values.organisation_id !== null &&
        values.organisation_id !== organisationId;
    // The accounts of another organisation mean nothing in this one.
    const form = useForm<AccountingSyncValues>({
        enabled: values.enabled && !isOther,
        organisation_id: organisationId,
        sync_from: isOther ? today : (values.sync_from ?? today),
        sales_account: isOther ? null : values.sales_account,
        payment_account: isOther ? null : values.payment_account,
        payment_accounts: isOther ? {} : { ...values.payment_accounts },
        tax_rates: isOther ? {} : { ...values.tax_rates },
    });
    const errors = form.errors;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update({ module: section.module, section: section.slug }), {
            preserveScroll: true,
        });
    }

    return (
        <div className="space-y-6">
            {isOther && (
                <Alert>
                    <TriangleAlert aria-hidden="true" />
                    <AlertTitle>{`${organisation} is new here`}</AlertTitle>
                    <AlertDescription>
                        {`The settings were made for another organisation in ${system}, so nothing is sent now. Choose the accounts of ${organisation} and switch the sync on. Invoices already sent to the other organisation from the first day below are sent to this one as well.`}
                    </AlertDescription>
                </Alert>
            )}

            {overview && (
                <SyncOverview overview={overview} canRun={isRunning} />
            )}

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps('enabled', errors.enabled)}
                            checked={form.data.enabled}
                            onCheckedChange={(checked) =>
                                form.setData('enabled', checked)
                            }
                        />
                        <Label htmlFor="enabled">
                            {`Send invoices to ${organisation} in ${system}`}
                        </Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        {`Invoices, credit notes, payments and refunds go there every few minutes, with the customer. Nothing comes back: record payments in the CRM, not in ${system}.`}
                    </p>
                    <InputError
                        id="enabled-error"
                        message={errors.enabled ?? errors.organisation_id}
                    />
                </div>

                <FormField
                    id="sync_from"
                    label="First day"
                    description="Invoices issued before this day are never sent. Choose a day from which none are in your books yet, or they appear twice."
                    error={errors.sync_from}
                >
                    <Input
                        {...controlProps('sync_from', errors.sync_from)}
                        type="date"
                        className="w-full sm:w-48"
                        value={form.data.sync_from ?? ''}
                        onChange={(event) =>
                            form.setData(
                                'sync_from',
                                event.target.value || null,
                            )
                        }
                    />
                </FormField>

                <Deferred data="choices" fallback={<LoadingChoices />}>
                    {choices ? (
                        <SyncChoices
                            system={system}
                            choices={choices}
                            methods={methods}
                            rates={rates}
                            values={form.data}
                            onChange={(changed) =>
                                form.setData((data) => ({
                                    ...data,
                                    ...changed,
                                }))
                            }
                            errors={errors}
                        />
                    ) : null}
                </Deferred>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </div>
    );
}

function LoadingChoices() {
    return (
        <div className="space-y-6" role="status">
            <span className="sr-only">Loading the accounts</span>
            <Skeleton className="h-16 w-full" />
            <Skeleton className="h-16 w-full" />
            <Skeleton className="h-16 w-full" />
        </div>
    );
}
