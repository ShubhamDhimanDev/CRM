import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    index,
    reorder,
    unarchive,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/PipelineController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PipelineCard } from '@/components/pipelines/admin/pipeline-card';
import { PipelineNameDialog } from '@/components/pipelines/admin/pipeline-name-dialog';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { fieldError } from '@/lib/form-errors';
import { moveItem } from '@/lib/move-item';
import type { PipelinesAdminPageProps } from '@/types';

/**
 * Pipelines and their stages (DES-0007 "Pipelines and stages"): add,
 * rename, reorder, archive and restore pipelines, choose the default, and
 * shape each pipeline's stages.
 */
export default function PipelinesAdmin({
    pipelines,
    purposes,
    requiredFieldOptions,
}: PipelinesAdminPageProps) {
    useAdminBreadcrumbs('Pipelines', index());

    const [isAdding, setIsAdding] = useState(false);
    const addButton = useRef<HTMLButtonElement>(null);
    const orderForm = useForm({ order: [] as number[] });
    const restoreForm = useForm({});
    const active = pipelines.filter(({ archived }) => !archived);
    const archived = pipelines.filter(({ archived }) => archived);

    function move(from: number, to: number) {
        if (orderForm.processing) {
            return;
        }

        const ids = moveItem(active, from, to).map(({ id }) => id);

        orderForm.transform(() => ({ order: ids }));
        orderForm.submit(reorder(), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Pipelines" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Pipelines"
                    description="The stages deals move through. New deals go into the default pipeline."
                />
                <Button
                    ref={addButton}
                    size="sm"
                    onClick={() => setIsAdding(true)}
                >
                    <Plus aria-hidden="true" />
                    Add a pipeline
                </Button>
            </div>

            {active.length === 0 ? (
                <EmptyState
                    title="There are no pipelines yet"
                    description="Add one to start taking deals."
                />
            ) : (
                <ul className="space-y-4" aria-label="Pipelines">
                    {active.map((pipeline, position) => (
                        <PipelineCard
                            key={pipeline.id}
                            pipeline={pipeline}
                            position={position}
                            count={active.length}
                            purposes={purposes}
                            requiredFieldOptions={requiredFieldOptions}
                            onMove={(target) => move(position, target)}
                        />
                    ))}
                </ul>
            )}

            <InputError
                role="alert"
                message={fieldError(orderForm.errors, 'order')}
            />

            {archived.length > 0 && (
                <section
                    className="space-y-2"
                    aria-labelledby="archived-pipelines"
                >
                    <h3 id="archived-pipelines" className="text-sm font-medium">
                        Archived pipelines
                    </h3>
                    <ul className="space-y-2">
                        {archived.map((pipeline) => (
                            <li
                                key={pipeline.id}
                                className="flex items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm"
                            >
                                <span className="min-w-0 break-words text-muted-foreground">
                                    {pipeline.name}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={restoreForm.processing}
                                    onClick={() =>
                                        restoreForm.submit(
                                            unarchive(pipeline.id),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Restore
                                    <span className="sr-only">
                                        {' '}
                                        {pipeline.name}
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <InputError
                        role="alert"
                        message={fieldError(restoreForm.errors, 'pipeline')}
                    />
                </section>
            )}

            {isAdding && (
                <PipelineNameDialog
                    onClose={() => setIsAdding(false)}
                    onReturnFocus={() => addButton.current?.focus()}
                />
            )}
        </>
    );
}
