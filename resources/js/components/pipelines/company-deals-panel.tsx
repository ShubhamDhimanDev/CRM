import { ContactDealsPanel } from '@/components/pipelines/contact-deals-panel';
import type { ContactDealsPanelProps } from '@/components/pipelines/contact-deals-panel';

/** The deals of everybody in a company, on the company page (Pipelines). */
export function CompanyDealsPanel(props: ContactDealsPanelProps) {
    return <ContactDealsPanel {...props} noun="company" />;
}
