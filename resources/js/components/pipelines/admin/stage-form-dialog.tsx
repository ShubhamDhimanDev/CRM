import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/Admin/StageController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { OptionChecklist } from '@/components/option-checklist';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    controlProps,
    describedBy,
    errorWithin,
    fieldError,
} from '@/lib/form-errors';
import type {
    AdminPipeline,
    AdminStage,
    ListOption,
    StagePurposeOption,
} from '@/types';

const NO_PURPOSE = 'none';

type Props = {
    pipeline: AdminPipeline;
    /** The stage to change; leave out to add an open stage. */
    stage?: AdminStage;
    purposes: StagePurposeOption[];
    requiredFieldOptions: ListOption[];
    onClose: () => void;
    onReturnFocus: () => void;
};

/**
 * Adds an open stage or changes a stage: its name, its purpose (open stages
 * only; other modules move deals to the stage with that purpose) and the
 * fields a deal needs before it enters the stage.
 */
export function StageFormDialog({
    pipeline,
    stage,
    purposes,
    requiredFieldOptions,
    onClose,
    onReturnFocus,
}: Props) {
    const isOpen = (stage?.type ?? 'open') === 'open';
    const takenPurposes = new Set(
        pipeline.stages
            .filter((other) => !other.archived && other.id !== stage?.id)
            .flatMap((other) => (other.purpose ? [other.purpose] : [])),
    );
    const purposeOptions = purposes.filter(
        ({ key }) => !takenPurposes.has(key) || key === stage?.purpose,
    );
    const keepsUnlistedPurpose =
        stage?.purpose &&
        !purposeOptions.some(({ key }) => key === stage.purpose);
    const fieldOptions = [
        ...requiredFieldOptions,
        ...(stage?.requiredFields ?? [])
            .filter(
                (field) =>
                    !requiredFieldOptions.some(({ value }) => value === field),
            )
            .map((field) => ({
                value: field,
                label: `${field} (no longer available)`,
            })),
    ];

    const form = useForm({
        name: stage?.name ?? '',
        purpose: stage?.purpose ?? '',
        required_fields: stage?.requiredFields ?? [],
    });

    return (
        <FormDialog
            title={
                stage ? `Edit ${stage.name}` : `Add a stage to ${pipeline.name}`
            }
            description={
                stage
                    ? 'Changes apply to deals that enter the stage from now on.'
                    : 'New stages go after the other open stages, before Won and Lost.'
            }
            submitLabel={stage ? 'Save' : 'Add stage'}
            isProcessing={form.processing}
            error={
                fieldError(form.errors, 'stage') ??
                fieldError(form.errors, 'type')
            }
            onSubmit={() =>
                form.submit(stage ? update(stage.id) : store(pipeline.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="stage-name" label="Name" error={form.errors.name}>
                <Input
                    {...controlProps('stage-name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={100}
                    required
                />
            </FormField>

            {isOpen && (
                <FormField
                    id="stage-purpose"
                    label="Purpose"
                    error={form.errors.purpose}
                    description="Other parts of the CRM move deals to the stage with a purpose, for example when a quote is sent. Each purpose fits one stage per pipeline."
                >
                    <Select
                        value={form.data.purpose || NO_PURPOSE}
                        onValueChange={(value) =>
                            form.setData(
                                'purpose',
                                value === NO_PURPOSE ? '' : value,
                            )
                        }
                    >
                        <SelectTrigger
                            {...controlProps(
                                'stage-purpose',
                                form.errors.purpose,
                            )}
                            className="w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NO_PURPOSE}>
                                No purpose
                            </SelectItem>
                            {keepsUnlistedPurpose && stage?.purpose && (
                                <SelectItem value={stage.purpose}>
                                    {stage.purpose} (its module is off)
                                </SelectItem>
                            )}
                            {purposeOptions.map((purpose) => (
                                <SelectItem
                                    key={purpose.key}
                                    value={purpose.key}
                                >
                                    {purpose.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FormField>
            )}

            <FormField
                id="stage-required-fields"
                label="Required before entering"
                error={errorWithin(form.errors, 'required_fields')}
                description="A deal needs these filled before it moves into this stage."
            >
                <OptionChecklist
                    options={fieldOptions}
                    label="Required fields"
                    value={form.data.required_fields}
                    onChange={(fields) =>
                        form.setData('required_fields', fields)
                    }
                    error={errorWithin(form.errors, 'required_fields')}
                    describedBy={describedBy('stage-required-fields')}
                />
            </FormField>
        </FormDialog>
    );
}
