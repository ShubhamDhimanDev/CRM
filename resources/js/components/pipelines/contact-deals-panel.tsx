import { Link } from '@inertiajs/react';
import { show } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { Money } from '@/components/money';
import { Badge } from '@/components/ui/badge';

type ContactDeal = {
    id: number;
    title: string;
    status: 'open' | 'won' | 'lost';
    stage: string;
    value: string | null;
    owner: string | null;
    /** On the company page: whose deal it is, and what it is about. */
    contact?: string;
    assets?: string | null;
};

export type ContactDealsPanelProps = {
    deals: ContactDeal[];
    /** All the contact's deals the user can see; at most 20 are listed. */
    total: number;
    labels: { singular: string; plural: string };
    /** Whose deals they are. */
    noun?: 'contact' | 'company';
};

const statusLabels: Record<ContactDeal['status'], string> = {
    open: 'Open',
    won: 'Won',
    lost: 'Lost',
};

/** The contact's deals on the contact page, open ones first (Pipelines). */
export function ContactDealsPanel({
    deals,
    total,
    labels,
    noun = 'contact',
}: ContactDealsPanelProps) {
    const plural = labels.plural.toLowerCase();

    if (deals.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No {plural} for this {noun}.
            </p>
        );
    }

    return (
        <div className="space-y-2">
            <ul className="divide-y panel" aria-label={labels.plural}>
                {deals.map((deal) => (
                    <li
                        key={deal.id}
                        className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-3 py-2 text-sm"
                    >
                        <div className="min-w-0">
                            <Link
                                href={show(deal.id)}
                                className="font-medium break-words underline-offset-4 hover:underline"
                            >
                                {deal.title}
                            </Link>
                            <p className="text-muted-foreground">
                                {[
                                    deal.stage,
                                    deal.contact,
                                    deal.assets,
                                    deal.owner,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            {deal.value !== null && (
                                <Money amount={deal.value} />
                            )}
                            <Badge
                                variant={
                                    deal.status === 'open'
                                        ? 'secondary'
                                        : 'outline'
                                }
                            >
                                {statusLabels[deal.status]}
                            </Badge>
                        </div>
                    </li>
                ))}
            </ul>
            {total > deals.length && (
                <p className="text-sm text-muted-foreground">
                    Showing {deals.length} of {total} {plural}.
                </p>
            )}
        </div>
    );
}
