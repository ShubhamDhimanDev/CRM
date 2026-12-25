import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import {
    arrayMove,
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { useForm } from '@inertiajs/react';
import { GripVertical } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { reorder } from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/StageController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { fieldError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import type { AdminPipeline, AdminStage, StagePurposeOption } from '@/types';

type Props = {
    pipeline: AdminPipeline;
    purposes: StagePurposeOption[];
    /** The row's menu of changes. */
    renderActions: (stage: AdminStage) => ReactNode;
};

const typeLabels: Record<AdminStage['type'], string> = {
    open: 'Open',
    won: 'Won',
    lost: 'Lost',
};

function StageSummary({
    stage,
    purposes,
}: {
    stage: AdminStage;
    purposes: StagePurposeOption[];
}) {
    const purpose = purposes.find(({ key }) => key === stage.purpose);
    const details = [
        stage.purpose ? `Purpose: ${purpose?.label ?? stage.purpose}` : null,
        stage.requiredFields.length > 0
            ? `${stage.requiredFields.length} required ${stage.requiredFields.length === 1 ? 'field' : 'fields'}`
            : null,
        `${stage.deals} ${stage.deals === 1 ? 'deal' : 'deals'}`,
    ].filter(Boolean);

    return (
        <div className="min-w-0 flex-1">
            <p className="flex flex-wrap items-center gap-2 font-medium break-words">
                {stage.name}
                {stage.type !== 'open' && (
                    <Badge variant="outline">{typeLabels[stage.type]}</Badge>
                )}
            </p>
            <p className="text-sm text-muted-foreground">
                {details.join(' · ')}
            </p>
        </div>
    );
}

function SortableStage({
    stage,
    purposes,
    actions,
    isDisabled,
}: {
    stage: AdminStage;
    purposes: StagePurposeOption[];
    actions: ReactNode;
    isDisabled: boolean;
}) {
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id: stage.id, disabled: isDisabled });

    return (
        <li
            ref={setNodeRef}
            style={{
                transform: transform
                    ? `translate3d(${transform.x}px, ${transform.y}px, 0)`
                    : undefined,
                transition,
            }}
            className={cn(
                'flex items-center gap-2 rounded-lg border bg-background p-3',
                isDragging && 'relative z-10 shadow-md',
            )}
        >
            <Button
                ref={setActivatorNodeRef}
                variant="ghost"
                size="icon"
                className="size-8 shrink-0 cursor-grab touch-none"
                aria-label={`Move ${stage.name}`}
                disabled={isDisabled}
                {...attributes}
                {...listeners}
            >
                <GripVertical aria-hidden="true" />
            </Button>
            <StageSummary stage={stage} purposes={purposes} />
            {actions}
        </li>
    );
}

/**
 * The stages of a pipeline. Open stages are reordered by dragging the
 * handle, or with the keyboard (Space, the arrow keys, Space); won and lost
 * stay last and do not move.
 */
export function StageList({ pipeline, purposes, renderActions }: Props) {
    const orderForm = useForm({ order: [] as number[] });
    const [pendingOrder, setPendingOrder] = useState<number[] | null>(null);
    const sensors = useSensors(
        useSensor(PointerSensor),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    const active = pipeline.stages.filter(({ archived }) => !archived);
    const open = active.filter(({ type }) => type === 'open');
    const closed = active.filter(({ type }) => type !== 'open');
    const openInOrder = pendingOrder
        ? pendingOrder
              .map((id) => open.find((stage) => stage.id === id))
              .filter((stage): stage is AdminStage => stage !== undefined)
        : open;

    function dragEnd({ active: dragged, over }: DragEndEvent) {
        if (!over || dragged.id === over.id || orderForm.processing) {
            return;
        }

        const ids = openInOrder.map(({ id }) => id);
        const next = arrayMove(
            ids,
            ids.indexOf(Number(dragged.id)),
            ids.indexOf(Number(over.id)),
        );

        setPendingOrder(next);
        orderForm.transform(() => ({ order: next }));
        orderForm.submit(reorder(pipeline.id), {
            preserveScroll: true,
            onFinish: () => setPendingOrder(null),
        });
    }

    return (
        <div className="space-y-2">
            <DndContext
                sensors={sensors}
                collisionDetection={closestCenter}
                onDragEnd={dragEnd}
            >
                <SortableContext
                    items={openInOrder.map(({ id }) => id)}
                    strategy={verticalListSortingStrategy}
                >
                    <ul
                        className="space-y-2"
                        aria-label={`Open stages of ${pipeline.name}`}
                    >
                        {openInOrder.map((stage) => (
                            <SortableStage
                                key={stage.id}
                                stage={stage}
                                purposes={purposes}
                                actions={renderActions(stage)}
                                isDisabled={
                                    openInOrder.length < 2 ||
                                    orderForm.processing
                                }
                            />
                        ))}
                    </ul>
                </SortableContext>
            </DndContext>

            <InputError
                role="alert"
                message={fieldError(orderForm.errors, 'order')}
            />

            <ul
                className="space-y-2"
                aria-label={`Closed stages of ${pipeline.name}`}
            >
                {closed.map((stage) => (
                    <li
                        key={stage.id}
                        className="flex items-center gap-2 rounded-lg border bg-muted/40 p-3"
                    >
                        <span className="size-8 shrink-0" aria-hidden="true" />
                        <StageSummary stage={stage} purposes={purposes} />
                        {renderActions(stage)}
                    </li>
                ))}
            </ul>
        </div>
    );
}
