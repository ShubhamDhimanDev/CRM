import { useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Modules/Automation/Http/Controllers/Admin/RuleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import { StepParamField } from '@/components/automation/admin/step-param-field';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    UNIT_OPTIONS,
    describeOffset,
    offsetAnchor,
} from '@/lib/automation-words';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    AutomationRuleSummary,
    AutomationStep,
    OffsetUnit,
    StepParam,
} from '@/types';

type StepData = {
    key: string;
    offset: {
        value: string;
        unit: OffsetUnit;
        at: string;
        business_days: boolean;
    } | null;
    params: Record<string, StepParam>;
};

type Props = {
    rule: AutomationRuleSummary;
    timezone: string;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** A waiting time held by a setting is changed there, not here. */
function initialStep({ key, offset, fields }: AutomationStep): StepData {
    return {
        key,
        offset:
            offset === null || offset.setting !== null
                ? null
                : {
                      value: String(offset.value ?? ''),
                      unit: offset.unit,
                      at: offset.at ?? '',
                      business_days: offset.businessDays,
                  },
        params: Object.fromEntries(
            fields.map(({ name, value }) => [name, value]),
        ),
    };
}

/** Changes when the steps of a rule run and with what. */
export function RuleDialog({ rule, timezone, onClose, onReturnFocus }: Props) {
    const form = useForm({ steps: rule.steps.map(initialStep) });
    const { data, setData, errors } = form;

    function changeStep(index: number, change: (step: StepData) => StepData) {
        setData((current) => ({
            steps: current.steps.map((step, position) =>
                position === index ? change(step) : step,
            ),
        }));
    }

    function changeOffset(
        index: number,
        values: Partial<NonNullable<StepData['offset']>>,
    ) {
        changeStep(index, (step) => ({
            ...step,
            offset: step.offset && { ...step.offset, ...values },
        }));
    }

    return (
        <FormDialog
            title={`Edit ${rule.name}`}
            description="Changes count from now on. Steps that are waiting already keep their time and values."
            submitLabel="Save"
            isProcessing={form.processing}
            error={fieldError(errors, 'rule') ?? fieldError(errors, 'steps')}
            onSubmit={() =>
                form.submit(update(rule.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            {rule.steps.map((step, index) => {
                const { offset, params } = data.steps[index];
                const id = `step-${index}`;
                const path = `steps.${index}`;
                const isCalendar =
                    offset?.unit === 'days' || offset?.unit === 'weeks';
                const valueError = fieldError(errors, `${path}.offset.value`);
                const atError = fieldError(errors, `${path}.offset.at`);

                return (
                    <fieldset
                        key={step.key}
                        className="grid min-w-0 gap-4 rounded-lg border p-4"
                    >
                        <legend className="px-1 text-sm font-medium">
                            {index + 1}. {step.label}
                        </legend>

                        {offset === null || step.offset === null ? (
                            <p className="text-sm text-muted-foreground">
                                {describeOffset(step.offset)}
                                {step.offset &&
                                    '. This waiting time comes from the settings.'}
                            </p>
                        ) : (
                            <>
                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                    <FormField
                                        id={`${id}-value`}
                                        label="How long"
                                        labelContext={`step ${index + 1}`}
                                        description={`Counted as time ${offsetAnchor(step.offset)}.`}
                                        error={valueError}
                                    >
                                        <Input
                                            {...controlProps(
                                                `${id}-value`,
                                                valueError,
                                            )}
                                            type="number"
                                            inputMode="numeric"
                                            min={0}
                                            step={1}
                                            value={offset.value}
                                            onChange={(event) =>
                                                changeOffset(index, {
                                                    value: event.target.value,
                                                })
                                            }
                                            required
                                        />
                                    </FormField>
                                    <SelectField
                                        id={`${id}-unit`}
                                        label="Unit"
                                        options={UNIT_OPTIONS}
                                        value={offset.unit}
                                        onChange={(value) => {
                                            const unit = UNIT_OPTIONS.find(
                                                (option) =>
                                                    option.value === value,
                                            )?.value;

                                            if (unit) {
                                                changeOffset(index, { unit });
                                            }
                                        }}
                                        error={fieldError(
                                            errors,
                                            `${path}.offset.unit`,
                                        )}
                                    />
                                </div>
                                {isCalendar && (
                                    <FormField
                                        id={`${id}-at`}
                                        label="Time of day (optional)"
                                        labelContext={`step ${index + 1}`}
                                        description={`In ${timezone} time.`}
                                        error={atError}
                                    >
                                        <Input
                                            {...controlProps(
                                                `${id}-at`,
                                                atError,
                                            )}
                                            type="time"
                                            value={offset.at}
                                            onChange={(event) =>
                                                changeOffset(index, {
                                                    at: event.target.value,
                                                })
                                            }
                                        />
                                    </FormField>
                                )}
                                {offset.unit === 'days' && (
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={offset.business_days}
                                            onCheckedChange={(checked) =>
                                                changeOffset(index, {
                                                    business_days:
                                                        checked === true,
                                                })
                                            }
                                        />
                                        Count business days only
                                        <span className="sr-only">
                                            {' '}
                                            (step {index + 1})
                                        </span>
                                    </label>
                                )}
                            </>
                        )}

                        {step.fields.map((field) => (
                            <StepParamField
                                key={field.name}
                                id={`${id}-${field.name}`}
                                field={field}
                                context={`step ${index + 1}`}
                                value={params[field.name] ?? null}
                                error={fieldError(
                                    errors,
                                    `${path}.params.${field.name}`,
                                )}
                                onChange={(value) =>
                                    changeStep(index, (current) => ({
                                        ...current,
                                        params: {
                                            ...current.params,
                                            [field.name]: value,
                                        },
                                    }))
                                }
                            />
                        ))}

                        {step.latestOnly && (
                            <p className="text-sm text-muted-foreground">
                                Left out when a later step of the same kind is
                                due as well.
                            </p>
                        )}
                    </fieldset>
                );
            })}
        </FormDialog>
    );
}
