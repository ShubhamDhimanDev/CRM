import { useDraggable } from '@dnd-kit/core';
import { Link } from '@inertiajs/react';
import { Clock, GripVertical } from 'lucide-react';
import type { ReactNode } from 'react';
import { show } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { Money } from '@/components/money';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cardLinkId, moveHandleId } from '@/lib/board';
import type { DraggedCard } from '@/lib/board';
import { timeSince } from '@/lib/time-since';
import { cn } from '@/lib/utils';
import type { BoardCard, BoardColumn } from '@/types';

const cardClasses =
    'relative space-y-2 rounded-md border bg-card p-3 text-sm text-card-foreground shadow-xs';

function CardContent({
    card,
    title,
    handle,
}: {
    card: BoardCard;
    title: ReactNode;
    handle?: ReactNode;
}) {
    return (
        <>
            <div className="flex items-start justify-between gap-2">
                <span className="min-w-0 font-medium break-words">{title}</span>
                <span className="flex shrink-0 items-center gap-1">
                    {card.priority !== 'normal' && (
                        <Badge
                            variant={
                                card.priority === 'high'
                                    ? 'destructive'
                                    : 'outline'
                            }
                        >
                            {card.priority === 'high' ? 'High' : 'Low'}
                            <span className="sr-only"> priority</span>
                        </Badge>
                    )}
                    {handle}
                </span>
            </div>
            <p className="break-words text-muted-foreground">{card.contact}</p>
            {card.value !== null && (
                <p>
                    <span className="sr-only">Value: </span>
                    <Money amount={card.value} />
                </p>
            )}
            <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                <span className="min-w-0 truncate">
                    <span className="sr-only">Owner: </span>
                    {card.owner?.name ?? 'Unassigned'}
                </span>
                <span className="flex shrink-0 items-center gap-1">
                    <Clock className="size-3" aria-hidden="true" />
                    <span className="sr-only">In this stage for </span>
                    <time dateTime={card.stageEnteredAt}>
                        {timeSince(card.stageEnteredAt)}
                    </time>
                </span>
            </div>
        </>
    );
}

type Props = {
    card: BoardCard;
    column: BoardColumn;
    /** While its last move waits for the server. */
    isMoving: boolean;
};

/**
 * A deal on the board. A click anywhere opens the deal. An open deal the
 * user may change is dragged from anywhere on the card; its move button is
 * for the keyboard.
 */
export function DealCard({ card, column, isMoving }: Props) {
    const canMove = card.canMove && column.type === 'open';
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        isDragging,
    } = useDraggable({
        id: card.id,
        data: { card, column } satisfies DraggedCard,
        disabled: !canMove || isMoving,
    });

    return (
        <div
            ref={setNodeRef}
            {...listeners}
            className={cn(
                cardClasses,
                'transition-colors [-webkit-touch-callout:none] hover:border-ring has-[a:focus-visible]:ring-[3px] has-[a:focus-visible]:ring-ring/50',
                canMove && 'cursor-grab select-none',
                isDragging && 'opacity-40',
            )}
        >
            <CardContent
                card={card}
                title={
                    <Link
                        id={cardLinkId(card.id)}
                        href={show(card.id)}
                        draggable={false}
                        className="outline-none after:absolute after:inset-0"
                    >
                        {card.title}
                    </Link>
                }
                handle={
                    canMove && (
                        <Button
                            {...attributes}
                            ref={setActivatorNodeRef}
                            id={moveHandleId(card.id)}
                            variant="ghost"
                            size="icon"
                            className="relative z-10 -my-1 -mr-1 size-7 cursor-grab text-muted-foreground"
                            aria-label={`Move ${card.title}`}
                        >
                            <GripVertical aria-hidden="true" />
                        </Button>
                    )
                }
            />
        </div>
    );
}

/** The card that follows the pointer. */
export function DealCardPreview({ card }: { card: BoardCard }) {
    return (
        <div className={cn(cardClasses, 'cursor-grabbing shadow-lg')}>
            <CardContent card={card} title={card.title} />
        </div>
    );
}
