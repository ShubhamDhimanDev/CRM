import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    archive,
    makeDefault,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/PipelineController';
import {
    archive as archiveStage,
    unarchive as unarchiveStage,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/StageController';
import { MoveButtons } from '@/components/admin/move-buttons';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import InputError from '@/components/input-error';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { PipelineNameDialog } from '@/components/pipelines/admin/pipeline-name-dialog';
import { StageFormDialog } from '@/components/pipelines/admin/stage-form-dialog';
import { StageList } from '@/components/pipelines/admin/stage-list';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { fieldError } from '@/lib/form-errors';
import type {
    AdminPipeline,
    AdminStage,
    ListOption,
    StagePurposeOption,
} from '@/types';

type Props = {
    pipeline: AdminPipeline;
    position: number;
    count: number;
    purposes: StagePurposeOption[];
    requiredFieldOptions: ListOption[];
    onMove: (position: number) => void;
};

type Dialog =
    | { kind: 'rename' }
    | { kind: 'archive' }
    | { kind: 'add-stage' }
    | { kind: 'edit-stage'; stage: AdminStage }
    | { kind: 'archive-stage'; stage: AdminStage };

/** One active pipeline: its name, default mark, stages and their changes. */
export function PipelineCard({
    pipeline,
    position,
    count,
    purposes,
    requiredFieldOptions,
    onMove,
}: Props) {
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const addStageButton = useRef<HTMLButtonElement>(null);
    const defaultForm = useForm({});
    const restoreForm = useForm({});
    const archivedStages = pipeline.stages.filter(({ archived }) => archived);
    const openStages = pipeline.stages.filter(
        ({ archived, type }) => !archived && type === 'open',
    );

    const pipelineActions: RowAction[] = [
        { label: 'Rename', onSelect: () => setDialog({ kind: 'rename' }) },
        ...(pipeline.isDefault
            ? []
            : [
                  {
                      label: 'Make default',
                      onSelect: () =>
                          defaultForm.submit(makeDefault(pipeline.id), {
                              preserveScroll: true,
                          }),
                  },
                  {
                      label: 'Archive',
                      isDestructive: true,
                      onSelect: () => setDialog({ kind: 'archive' }),
                  },
              ]),
    ];

    function stageActions(stage: AdminStage): RowAction[] {
        return [
            {
                label: 'Edit',
                onSelect: () => setDialog({ kind: 'edit-stage', stage }),
            },
            ...(stage.type === 'open' && openStages.length > 1
                ? [
                      {
                          label: 'Archive',
                          isDestructive: true,
                          onSelect: () =>
                              setDialog({ kind: 'archive-stage', stage }),
                      },
                  ]
                : []),
        ];
    }

    const closeDialog = () => setDialog(null);
    const focusAddStage = () => addStageButton.current?.focus();

    return (
        <li className="space-y-4 rounded-xl border p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2 className="flex flex-wrap items-center gap-2 text-base font-semibold break-words">
                        {pipeline.name}
                        {pipeline.isDefault && <Badge>Default</Badge>}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {pipeline.openDeals}{' '}
                        {pipeline.openDeals === 1 ? 'open deal' : 'open deals'}
                    </p>
                </div>
                <div className="flex items-center gap-1">
                    {count > 1 && (
                        <MoveButtons
                            label={pipeline.name}
                            position={position}
                            count={count}
                            onMove={onMove}
                        />
                    )}
                    <RowActions
                        label={`Actions for ${pipeline.name}`}
                        actions={pipelineActions}
                        triggerRef={menuButton}
                    />
                </div>
            </div>

            <InputError
                role="alert"
                message={fieldError(defaultForm.errors, 'pipeline')}
            />

            <StageList
                pipeline={pipeline}
                purposes={purposes}
                renderActions={(stage) => (
                    <RowActions
                        label={`Actions for ${stage.name}`}
                        actions={stageActions(stage)}
                    />
                )}
            />

            <Button
                ref={addStageButton}
                variant="outline"
                size="sm"
                onClick={() => setDialog({ kind: 'add-stage' })}
            >
                <Plus aria-hidden="true" />
                Add a stage
            </Button>

            {archivedStages.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-medium">Archived stages</h3>
                    <ul className="space-y-2">
                        {archivedStages.map((stage) => (
                            <li
                                key={stage.id}
                                className="flex items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm"
                            >
                                <span className="min-w-0 break-words text-muted-foreground">
                                    {stage.name}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={restoreForm.processing}
                                    onClick={() =>
                                        restoreForm.submit(
                                            unarchiveStage(stage.id),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Restore
                                    <span className="sr-only">
                                        {' '}
                                        {stage.name}
                                    </span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <InputError
                        role="alert"
                        message={fieldError(restoreForm.errors, 'stage')}
                    />
                </div>
            )}

            {dialog?.kind === 'rename' && (
                <PipelineNameDialog
                    pipeline={pipeline}
                    onClose={closeDialog}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}

            {dialog?.kind === 'archive' && (
                <ConfirmActionDialog
                    title={`Archive ${pipeline.name}?`}
                    description="It leaves the board and new deals cannot go into it. Pipelines with open deals cannot be archived. You can restore it later."
                    submitLabel="Archive pipeline"
                    action={archive(pipeline.id)}
                    errorKey="pipeline"
                    onClose={closeDialog}
                    onReturnFocus={() => menuButton.current?.focus()}
                />
            )}

            {(dialog?.kind === 'add-stage' ||
                dialog?.kind === 'edit-stage') && (
                <StageFormDialog
                    pipeline={pipeline}
                    stage={
                        dialog.kind === 'edit-stage' ? dialog.stage : undefined
                    }
                    purposes={purposes}
                    requiredFieldOptions={requiredFieldOptions}
                    onClose={closeDialog}
                    onReturnFocus={focusAddStage}
                />
            )}

            {dialog?.kind === 'archive-stage' && (
                <ConfirmActionDialog
                    title={`Archive ${dialog.stage.name}?`}
                    description="The stage leaves the board. A stage that still holds deals cannot be archived: move them first. You can restore it later."
                    submitLabel="Archive stage"
                    action={archiveStage(dialog.stage.id)}
                    errorKey="stage"
                    onClose={closeDialog}
                    onReturnFocus={focusAddStage}
                />
            )}
        </li>
    );
}
