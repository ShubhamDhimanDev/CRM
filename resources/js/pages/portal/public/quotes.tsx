import { quotes as quotesPage } from '@/actions/App/Modules/Portal/Http/Controllers/PortalController';
import { CursorPagination } from '@/components/cursor-pagination';
import { EmptyState } from '@/components/empty-state';
import { PortalQuotes } from '@/components/portal/portal-lists';
import { PortalPage } from '@/components/portal/portal-page';
import type { PortalQuotesPageProps } from '@/types';

export default function PortalQuotesPage({
    quotes,
    ...page
}: PortalQuotesPageProps) {
    return (
        <PortalPage {...page} title="Quotes" current={quotesPage.url()}>
            {quotes.data.length === 0 ? (
                <EmptyState title="You have no quotes yet" />
            ) : (
                <PortalQuotes quotes={quotes.data} />
            )}
            <CursorPagination page={quotes} label="Pages of quotes" />
        </PortalPage>
    );
}
