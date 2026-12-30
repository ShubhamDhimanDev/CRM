import { invoices as invoicesPage } from '@/actions/App/Modules/Portal/Http/Controllers/PortalController';
import { CursorPagination } from '@/components/cursor-pagination';
import { EmptyState } from '@/components/empty-state';
import { PortalInvoices } from '@/components/portal/portal-lists';
import { PortalPage } from '@/components/portal/portal-page';
import type { PortalInvoicesPageProps } from '@/types';

export default function PortalInvoicesPage({
    invoices,
    ...page
}: PortalInvoicesPageProps) {
    return (
        <PortalPage {...page} title="Invoices" current={invoicesPage.url()}>
            {invoices.data.length === 0 ? (
                <EmptyState title="You have no invoices yet" />
            ) : (
                <PortalInvoices invoices={invoices.data} />
            )}
            <CursorPagination page={invoices} label="Pages of invoices" />
        </PortalPage>
    );
}
