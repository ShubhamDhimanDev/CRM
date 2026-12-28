import type { CSSProperties } from 'react';
import { Money } from '@/components/money';
import type { PipelineSum } from '@/types';

/**
 * Open value per stage as bars, one table per pipeline. All bars share one
 * scale, so stages of different pipelines can be compared.
 */
export function OpenByStage({
    pipelines,
    plural,
}: {
    pipelines: PipelineSum[];
    plural: string;
}) {
    const highest = Math.max(
        ...pipelines.flatMap(({ stages }) =>
            stages.map(({ value }) => Number(value)),
        ),
        0,
    );

    return (
        <div className="space-y-6">
            {pipelines.map((pipeline) => (
                <table key={pipeline.id} className="w-full text-sm">
                    <caption
                        className={
                            pipelines.length > 1
                                ? 'pb-2 text-left font-medium'
                                : 'sr-only'
                        }
                    >
                        {pipeline.name}
                    </caption>
                    <thead className="sr-only">
                        <tr>
                            <th scope="col">Stage</th>
                            <th scope="col">{plural}</th>
                            <th scope="col">Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        {pipeline.stages.map((stage, position) => (
                            <tr
                                key={stage.id}
                                className="grid grid-cols-[1fr_auto_auto] items-baseline gap-x-3 py-2"
                            >
                                <th
                                    scope="row"
                                    className="min-w-0 text-left font-normal break-words"
                                >
                                    {stage.name}
                                </th>
                                <td className="text-muted-foreground tabular-nums">
                                    {stage.count}
                                </td>
                                <td className="min-w-24 text-right">
                                    <Money amount={stage.value} />
                                </td>
                                <td
                                    aria-hidden="true"
                                    className="col-span-3 pt-1.5"
                                >
                                    <div
                                        className="h-2.5 animate-grow-right rounded-r-[4px] bg-primary"
                                        style={
                                            {
                                                '--stagger': position,
                                                width: `${highest > 0 ? (Number(stage.value) / highest) * 100 : 0}%`,
                                            } as CSSProperties
                                        }
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            ))}
        </div>
    );
}
