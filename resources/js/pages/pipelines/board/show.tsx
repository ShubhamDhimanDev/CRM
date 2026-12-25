import { Head, router } from '@inertiajs/react';
import {
    index,
    show,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/BoardController';
import Heading from '@/components/heading';
import { BoardColumns } from '@/components/pipelines/board/board-columns';
import { NewDealButton } from '@/components/pipelines/deals/new-deal-button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { BoardPageProps } from '@/types';

export default function Board({
    pipeline,
    pipelines,
    columns,
    closedDaysShown,
    customFieldLayout,
    labels,
    can,
}: BoardPageProps) {
    const dealsLabel = labels.plural.toLowerCase();

    return (
        <>
            <Head title={`${pipeline.name} board`} />
            <div className="flex w-full min-w-0 flex-col gap-4 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        variant="small"
                        title={pipeline.name}
                        description={`Your ${dealsLabel} by stage, the latest to arrive first.`}
                    />
                    <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                        {pipelines.length > 1 && (
                            <Select
                                value={String(pipeline.id)}
                                onValueChange={(id) =>
                                    router.visit(show(Number(id)))
                                }
                            >
                                <SelectTrigger
                                    className="w-full sm:w-56"
                                    aria-label="Pipeline"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {pipelines.map((option) => (
                                        <SelectItem
                                            key={option.id}
                                            value={String(option.id)}
                                        >
                                            {option.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        {can.create && (
                            <NewDealButton
                                key={pipeline.id}
                                pipelines={pipelines}
                                pipelineId={pipeline.id}
                                customFieldLayout={customFieldLayout}
                                labels={labels}
                            />
                        )}
                    </div>
                </div>

                <BoardColumns
                    pipelineId={pipeline.id}
                    columns={columns}
                    closedDaysShown={closedDaysShown}
                    customFieldLayout={customFieldLayout}
                    dealsLabel={dealsLabel}
                />
            </div>
        </>
    );
}

Board.layout = {
    breadcrumbs: [{ title: 'Board', href: index() }],
};
