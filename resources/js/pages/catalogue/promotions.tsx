import { Head } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { index as catalogue } from '@/actions/App/Modules/Catalogue/Http/Controllers/ItemController';
import { index } from '@/actions/App/Modules/Catalogue/Http/Controllers/PromotionController';
import { PromotionDialog } from '@/components/catalogue/promotion-dialog';
import { ListCell } from '@/components/data-table/list-cell';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrency } from '@/hooks/use-currency';
import { describePromotion } from '@/lib/catalogue';
import type { Promotion, PromotionsPageProps } from '@/types';

/** The promotions that quotes get by themselves (DES-0027, TASK-0271). */
export default function Promotions({
    promotions,
    choices,
    tax,
    can,
}: PromotionsPageProps) {
    const [editing, setEditing] = useState<{
        promotion: Promotion | null;
    } | null>(null);
    const opener = useRef<HTMLButtonElement | null>(null);
    const currency = useCurrency();

    function scopeText({ kind, scope, items }: Promotion): string {
        if (kind === 'first_order') {
            return 'The whole quote';
        }

        return scope === 'items'
            ? items.map(({ name }) => name).join(', ')
            : (choices.scopes.find(({ value }) => value === scope)?.label ??
                  '');
    }

    return (
        <>
            <Head title="Promotions" />
            <div className="w-full max-w-5xl space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <Heading
                        title="Promotions"
                        description="Quotes get these by themselves on the days they run. Promotions are not added up: the customer gets the best one."
                    />
                    {can.update && (
                        <Button
                            onClick={(event) => {
                                opener.current = event.currentTarget;
                                setEditing({ promotion: null });
                            }}
                        >
                            <Plus aria-hidden="true" />
                            Add promotion
                        </Button>
                    )}
                </div>

                {promotions.length === 0 ? (
                    <EmptyState
                        title="There are no promotions yet"
                        description="Such as buy 4 and pay for 3, an amount off each, or a percentage off a first order."
                    />
                ) : (
                    <ul className="space-y-2" aria-label="Promotions">
                        {promotions.map((promotion) => (
                            <li
                                key={promotion.id}
                                className="flex items-start gap-3 panel p-4"
                            >
                                <div className="min-w-0 flex-1 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-medium break-words">
                                            {promotion.name}
                                        </p>
                                        <Badge
                                            variant={
                                                promotion.status.value ===
                                                'running'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {promotion.status.label}
                                        </Badge>
                                    </div>
                                    <p className="text-sm">
                                        {describePromotion(promotion, currency)}
                                    </p>
                                    <p className="line-clamp-2 text-sm break-words text-muted-foreground">
                                        {scopeText(promotion)}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        From{' '}
                                        <ListCell
                                            type="date"
                                            value={promotion.startsOn}
                                        />
                                        {promotion.endsOn ? (
                                            <>
                                                {' '}
                                                to{' '}
                                                <ListCell
                                                    type="date"
                                                    value={promotion.endsOn}
                                                />
                                            </>
                                        ) : (
                                            ', without an end'
                                        )}
                                    </p>
                                </div>
                                {can.update && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Edit ${promotion.name}`}
                                        onClick={(event) => {
                                            opener.current =
                                                event.currentTarget;
                                            setEditing({ promotion });
                                        }}
                                    >
                                        <Pencil aria-hidden="true" />
                                        Edit
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {editing && (
                <PromotionDialog
                    promotion={editing.promotion}
                    choices={choices}
                    tax={tax}
                    onClose={() => setEditing(null)}
                    onReturnFocus={() => opener.current?.focus()}
                />
            )}
        </>
    );
}

Promotions.layout = {
    breadcrumbs: [
        { title: 'Catalogue', href: catalogue() },
        { title: 'Promotions', href: index() },
    ],
};
