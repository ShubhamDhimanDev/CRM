import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/AssignmentRuleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import InputError from '@/components/input-error';
import { RotationEditor } from '@/components/leads/admin/rotation-editor';
import { OptionChecklist } from '@/components/option-checklist';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { ASSIGNMENT_CONDITIONS, optionsWith } from '@/lib/assignment-options';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type {
    AssignmentChoices,
    AssignmentRuleSummary,
    AssignmentStrategy,
} from '@/types';

type Props = {
    /** The rule to change; leave out to add one. */
    rule?: AssignmentRuleSummary;
    choices: AssignmentChoices;
    onClose: () => void;
    onReturnFocus: () => void;
};

const STRATEGIES: { value: AssignmentStrategy; label: string }[] = [
    { value: 'round_robin', label: 'Several users in turn' },
    { value: 'fixed', label: 'Always the same user' },
];

/** Adds an assignment rule or changes one. */
export function AssignmentRuleDialog({
    rule,
    choices,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        name: rule?.name ?? '',
        strategy: rule?.strategy ?? ('round_robin' as AssignmentStrategy),
        users: rule?.users ?? [],
        team_id: rule?.teamId ?? null,
        is_active: rule?.isActive ?? true,
        conditions: rule?.conditions ?? {
            pipelines: [],
            sources: [],
            service_areas: [],
            channels: [],
        },
    });
    const { data, setData, errors } = form;
    const usersError = errorWithin(errors, 'users');

    function submit() {
        // The others stay in the form, in case the choice is changed back.
        form.transform((values) => ({
            ...values,
            users:
                values.strategy === 'fixed'
                    ? values.users.slice(0, 1)
                    : values.users,
        }));
        form.submit(rule ? update(rule.id) : store(), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <FormDialog
            title={rule ? `Edit ${rule.name}` : 'Add a rule'}
            description={
                rule
                    ? 'Leads that already came in keep their owner.'
                    : 'It goes last. The first rule that matches a lead decides, so move it up if it should come earlier.'
            }
            submitLabel={rule ? 'Save' : 'Add rule'}
            isProcessing={form.processing}
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField id="rule-name" label="Name" error={errors.name}>
                <Input
                    {...controlProps('rule-name', errors.name)}
                    value={data.name}
                    onChange={(event) => setData('name', event.target.value)}
                    maxLength={100}
                    required
                />
            </FormField>

            <fieldset className="grid gap-6 rounded-lg border p-4">
                <legend className="px-1 text-sm font-medium">
                    Which leads
                </legend>
                <p className="text-sm text-muted-foreground">
                    Choose nothing in a list if it does not matter. With nothing
                    chosen at all, the rule is for every lead.
                </p>
                {ASSIGNMENT_CONDITIONS.map((condition) => {
                    const { key, label } = condition;
                    const error = errorWithin(errors, `conditions.${key}`);
                    const options = optionsWith(
                        choices[condition.choices],
                        rule?.conditions[key] ?? [],
                    );

                    return options.length === 0 ? null : (
                        <div key={key} className="grid gap-2">
                            <span
                                className="text-sm font-medium"
                                aria-hidden="true"
                            >
                                {label} is one of
                            </span>
                            <OptionChecklist
                                options={options}
                                label={`${label} is one of`}
                                value={data.conditions[key]}
                                onChange={(value) =>
                                    setData((current) => ({
                                        ...current,
                                        conditions: {
                                            ...current.conditions,
                                            [key]: value,
                                        },
                                    }))
                                }
                                error={error}
                                describedBy={`rule-${key}-error`}
                            />
                            <InputError
                                id={`rule-${key}-error`}
                                message={error}
                            />
                        </div>
                    );
                })}
            </fieldset>

            <fieldset className="grid gap-6 rounded-lg border p-4">
                <legend className="px-1 text-sm font-medium">
                    Who gets them
                </legend>
                <SelectField
                    id="rule-strategy"
                    label="Give the leads to"
                    options={STRATEGIES}
                    value={data.strategy}
                    onChange={(strategy) =>
                        setData(
                            'strategy',
                            strategy === 'fixed' ? 'fixed' : 'round_robin',
                        )
                    }
                    error={errors.strategy}
                />
                {data.strategy === 'fixed' ? (
                    <SelectField
                        id="rule-users"
                        label="User"
                        options={optionsWith(
                            choices.people,
                            data.users.slice(0, 1),
                            'deactivated',
                        )}
                        value={data.users[0] ?? null}
                        onChange={(userId) =>
                            setData('users', userId === null ? [] : [userId])
                        }
                        placeholder="Choose a user"
                        error={usersError}
                    />
                ) : (
                    <RotationEditor
                        people={choices.people}
                        value={data.users}
                        onChange={(users) => setData('users', users)}
                        error={usersError}
                    />
                )}
                <SelectField
                    id="rule-team"
                    label="Team"
                    options={optionsWith(
                        choices.teams,
                        rule?.teamId ? [rule.teamId] : [],
                    )}
                    value={data.team_id}
                    onChange={(teamId) => setData('team_id', teamId)}
                    emptyLabel="The user's own team"
                    error={errors.team_id}
                />
            </fieldset>

            <label className="flex items-center gap-2 text-sm">
                <Checkbox
                    checked={data.is_active}
                    onCheckedChange={(checked) =>
                        setData('is_active', checked === true)
                    }
                />
                Use this rule
            </label>
        </FormDialog>
    );
}
