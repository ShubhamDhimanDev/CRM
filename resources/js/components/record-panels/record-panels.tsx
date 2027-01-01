import type { ComponentType } from 'react';
import { InvoiceSyncPanel } from '@/components/accounting/invoice-sync-panel';
import { DealSummaryPanel } from '@/components/ai/deal-summary-panel';
import { ScheduledStepsPanel } from '@/components/automation/scheduled-steps-panel';
import { CompanyCreditPanel } from '@/components/billing/company-credit-panel';
import { DealInvoicesPanel } from '@/components/billing/deal-invoices-panel';
import { BouncedEmailPanel } from '@/components/communications/bounced-email-panel';
import { ChatsPanel } from '@/components/communications/chats-panel';
import { ContactMarketingPanel } from '@/components/communications/contact-marketing-panel';
import { DealAttributionPanel } from '@/components/leads/deal-attribution-panel';
import { DealProductsPanel } from '@/components/leads/deal-products-panel';
import { DealScorePanel } from '@/components/leads/deal-score-panel';
import { InvoicePaymentsPanel } from '@/components/payments/invoice-payments-panel';
import { CompanyDealsPanel } from '@/components/pipelines/company-deals-panel';
import { ContactDealsPanel } from '@/components/pipelines/contact-deals-panel';
import { DealCompanyPanel } from '@/components/pipelines/deal-company-panel';
import { EmailHoldPanel } from '@/components/portal/email-hold-panel';
import { DealQuotesPanel } from '@/components/quotes/deal-quotes-panel';
import { DealBookingsPanel } from '@/components/scheduling/deal-bookings-panel';
import { ServiceRemindersPanel } from '@/components/scheduling/service-reminders-panel';
import type { RecordPanel } from '@/types';

/**
 * The frontend side of the contact, company, deal and invoice panel registries: a module that
 * registers a panel on the server adds its component here under the same
 * name. A panel without a component here is left out, so an older frontend
 * never breaks the page.
 */
type PanelComponent = ComponentType<Record<string, unknown>>;

/** Each panel's props come from its own module's server code. */
const components: Record<string, PanelComponent> = {
    'accounting/invoice-sync': InvoiceSyncPanel as unknown as PanelComponent,
    'ai/deal-summary': DealSummaryPanel as unknown as PanelComponent,
    'automation/scheduled-steps':
        ScheduledStepsPanel as unknown as PanelComponent,
    'billing/company-credit': CompanyCreditPanel as unknown as PanelComponent,
    'billing/deal-invoices': DealInvoicesPanel as unknown as PanelComponent,
    'communications/bounced-email':
        BouncedEmailPanel as unknown as PanelComponent,
    'communications/chats': ChatsPanel as unknown as PanelComponent,
    'communications/contact-marketing':
        ContactMarketingPanel as unknown as PanelComponent,
    'leads/deal-attribution': DealAttributionPanel as unknown as PanelComponent,
    'leads/deal-products': DealProductsPanel as unknown as PanelComponent,
    'leads/deal-score': DealScorePanel as unknown as PanelComponent,
    'payments/invoice-payments':
        InvoicePaymentsPanel as unknown as PanelComponent,
    'pipelines/company-deals': CompanyDealsPanel as unknown as PanelComponent,
    'pipelines/contact-deals': ContactDealsPanel as unknown as PanelComponent,
    'pipelines/deal-company': DealCompanyPanel as unknown as PanelComponent,
    'portal/email-hold': EmailHoldPanel as unknown as PanelComponent,
    'quotes/deal-quotes': DealQuotesPanel as unknown as PanelComponent,
    'scheduling/deal-bookings': DealBookingsPanel as unknown as PanelComponent,
    'scheduling/service-reminders':
        ServiceRemindersPanel as unknown as PanelComponent,
};

/** The panels other modules add to a record page, each in its own section. */
export function RecordPanels({ panels }: { panels: RecordPanel[] }) {
    return panels.map((panel) => {
        const Component = components[panel.component] as
            | PanelComponent
            | undefined;

        if (!Component) {
            return null;
        }

        return (
            <section
                key={panel.key}
                aria-labelledby={`panel-${panel.key}`}
                className="space-y-4 panel p-5 md:p-6"
            >
                <h2 id={`panel-${panel.key}`} className="text-xl font-medium">
                    {headingOf(panel)}
                </h2>
                <Component {...panel.props} />
            </section>
        );
    });
}

/** A panel may send its own heading as `props.labels.plural`. */
function headingOf(panel: RecordPanel): string {
    const labels = panel.props.labels as { plural?: unknown } | undefined;

    return typeof labels?.plural === 'string' ? labels.plural : panel.label;
}
