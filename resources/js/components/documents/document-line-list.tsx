import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { Announcements, DragEndEvent } from '@dnd-kit/core';
import {
    SortableContext,
    sortableKeyboardCoordinates,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import type { ComponentProps } from 'react';
import { DocumentLineCard } from '@/components/documents/document-line-card';
import { moveItem } from '@/lib/move-item';
import { quantitiesByItem } from '@/lib/document-builder';
import type { DocumentLineValues } from '@/lib/document-builder';
import type { DocumentLineTotals } from '@/types';

type Props = Pick<
    ComponentProps<typeof DocumentLineCard>,
    'currency' | 'tax' | 'isUpdating' | 'seesCost' | 'errors'
> & {
    lines: DocumentLineValues[];
    showsStock: boolean;
    /** By the key of the line. */
    lineTotals: Partial<Record<string, DocumentLineTotals>>;
    onChange: (
        line: DocumentLineValues,
        changes: Partial<DocumentLineValues>,
    ) => void;
    onReorder: (lines: DocumentLineValues[]) => void;
    onRemove: (line: DocumentLineValues) => void;
};

/**
 * The lines in the order they print. They are moved by dragging the handle,
 * or with the keyboard (Space, the arrow keys, Space).
 */
export function DocumentLineList({
    lines,
    showsStock,
    lineTotals,
    onChange,
    onReorder,
    onRemove,
    ...shared
}: Props) {
    const sensors = useSensors(
        useSensor(PointerSensor),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    const quantities = quantitiesByItem(lines);
    const numberOf = (key: string | number) =>
        lines.findIndex((line) => line.key === key) + 1;

    const announcements: Announcements = {
        onDragStart: ({ active }) => `Picked up line ${numberOf(active.id)}.`,
        onDragOver: ({ active, over }) =>
            over
                ? `Line ${numberOf(active.id)} is at place ${numberOf(over.id)}.`
                : undefined,
        onDragEnd: ({ active, over }) =>
            over
                ? `Line ${numberOf(active.id)} moved to place ${numberOf(over.id)}.`
                : `Line ${numberOf(active.id)} stays where it was.`,
        onDragCancel: ({ active }) =>
            `Line ${numberOf(active.id)} stays where it was.`,
    };

    function dragEnd({ active, over }: DragEndEvent) {
        if (over && active.id !== over.id) {
            onReorder(
                moveItem(lines, numberOf(active.id) - 1, numberOf(over.id) - 1),
            );
        }
    }

    return (
        <DndContext
            sensors={sensors}
            collisionDetection={closestCenter}
            accessibility={{ announcements }}
            onDragEnd={dragEnd}
        >
            <SortableContext
                items={lines.map(({ key }) => key)}
                strategy={verticalListSortingStrategy}
            >
                <ol className="space-y-3" aria-label="Lines">
                    {lines.map((line, index) => (
                        <DocumentLineCard
                            key={line.key}
                            {...shared}
                            line={line}
                            number={index + 1}
                            totals={lineTotals[line.key]}
                            wanted={
                                showsStock && line.catalogue_item_id !== null
                                    ? quantities.get(line.catalogue_item_id)
                                    : undefined
                            }
                            canMove={lines.length > 1}
                            onChange={(changes) => onChange(line, changes)}
                            onRemove={() => onRemove(line)}
                        />
                    ))}
                </ol>
            </SortableContext>
        </DndContext>
    );
}
