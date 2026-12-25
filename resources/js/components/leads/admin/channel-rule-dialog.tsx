import { useForm } from '@inertiajs/react';
import {
    store,
    update,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/ChannelRuleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { SelectField } from '@/components/admin/select-field';
import InputError from '@/components/input-error';
import { OptionChecklist } from '@/components/option-checklist';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { controlProps, errorWithin, fieldError } from '@/lib/form-errors';
import type { ChannelRulesPageProps, ChannelRuleSummary } from '@/types';

type Props = Omit<ChannelRulesPageProps, 'rules'> & {
    /** The rule to change; leave out to add one. */
    rule?: ChannelRuleSummary;
    onClose: () => void;
    onReturnFocus: () => void;
};

const TEXT_CONDITIONS = [
    {
        key: 'utm_medium',
        label: 'utm_medium is one of',
        placeholder: 'cpc, ppc, paid',
    },
    {
        key: 'utm_source',
        label: 'utm_source is one of',
        placeholder: 'google, bing',
    },
    {
        key: 'referrer_domains',
        label: 'Came from one of these websites',
        placeholder: 'facebook.com, google.*',
    },
] as const;

const FLAG_CONDITIONS = [
    {
        key: 'has_referrer',
        label: 'Came from another website',
    },
    { key: 'has_utm', label: 'Has campaign tags (UTM)' },
] as const;

const YES_NO = [
    { value: 'yes', label: 'Yes' },
    { value: 'no', label: 'No' },
];

function yesNo(value: boolean | null): string | null {
    if (value === null) {
        return null;
    }

    return value ? 'yes' : 'no';
}

/** Adds a channel rule or changes one. */
export function ChannelRuleDialog({
    rule,
    channels,
    sourceTypes,
    clickIds,
    onClose,
    onReturnFocus,
}: Props) {
    const conditions = rule?.conditions ?? {};
    const form = useForm({
        name: rule?.name ?? '',
        channel: rule?.channel ?? '',
        is_active: rule?.isActive ?? true,
        conditions: {
            utm_medium: (conditions.utm_medium ?? []).join(', '),
            utm_source: (conditions.utm_source ?? []).join(', '),
            referrer_domains: (conditions.referrer_domains ?? []).join(', '),
            click_ids: conditions.click_ids ?? [],
            source_types: conditions.source_types ?? [],
            has_referrer: conditions.has_referrer ?? null,
            has_utm: conditions.has_utm ?? null,
        },
    });
    const { data, setData, errors } = form;
    // Removed channels and unknown click ids the rule uses stay in the lists.
    const channelOptions =
        !rule || channels.some(({ value }) => value === rule.channel)
            ? channels
            : [...channels, { value: rule.channel, label: rule.channelLabel }];
    const clickIdOptions = [
        ...new Set([...clickIds, ...(conditions.click_ids ?? [])]),
    ].map((name) => ({ value: name, label: name }));
    const checklists = [
        { key: 'click_ids', label: 'Has a click ID', options: clickIdOptions },
        {
            key: 'source_types',
            label: 'Source is one of',
            options: sourceTypes,
        },
    ] as const;

    function setCondition(values: Partial<typeof data.conditions>) {
        setData((current) => ({
            ...current,
            conditions: { ...current.conditions, ...values },
        }));
    }

    return (
        <FormDialog
            title={rule ? `Edit ${rule.name}` : 'Add a rule'}
            description={
                rule
                    ? 'Leads that already came in keep their channel.'
                    : 'It goes last. The first rule that matches a lead decides, so move it up if it should come earlier.'
            }
            submitLabel={rule ? 'Save' : 'Add rule'}
            isProcessing={form.processing}
            error={fieldError(errors, 'conditions')}
            onSubmit={() =>
                form.submit(rule ? update(rule.id) : store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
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
            <SelectField
                id="rule-channel"
                label="Channel"
                options={channelOptions}
                value={data.channel}
                onChange={(channel) => setData('channel', channel ?? '')}
                placeholder="Choose a channel"
                error={errors.channel}
            />

            <fieldset className="grid gap-6 rounded-lg border p-4">
                <legend className="px-1 text-sm font-medium">
                    When all of these are true
                </legend>
                <p className="text-sm text-muted-foreground">
                    Set at least one. Separate several values with commas; one
                    of them is enough.
                </p>
                {TEXT_CONDITIONS.map(({ key, label, placeholder }) => {
                    const id = `rule-${key}`;
                    const error = fieldError(errors, `conditions.${key}`);

                    return (
                        <FormField
                            key={key}
                            id={id}
                            label={label}
                            error={error}
                        >
                            <Input
                                {...controlProps(id, error)}
                                value={data.conditions[key]}
                                onChange={(event) =>
                                    setCondition({ [key]: event.target.value })
                                }
                                placeholder={placeholder}
                                spellCheck={false}
                            />
                        </FormField>
                    );
                })}
                {FLAG_CONDITIONS.map(({ key, label }) => (
                    <SelectField
                        key={key}
                        id={`rule-${key}`}
                        label={label}
                        options={YES_NO}
                        value={yesNo(data.conditions[key])}
                        onChange={(value) =>
                            setCondition({
                                [key]: value === null ? null : value === 'yes',
                            })
                        }
                        emptyLabel="Does not matter"
                        error={fieldError(errors, `conditions.${key}`)}
                    />
                ))}
                {checklists.map(({ key, label, options }) => {
                    const error = errorWithin(errors, `conditions.${key}`);

                    return (
                        <div key={key} className="grid gap-2">
                            <span
                                className="text-sm font-medium"
                                aria-hidden="true"
                            >
                                {label}
                            </span>
                            <OptionChecklist
                                options={options}
                                label={label}
                                value={data.conditions[key]}
                                onChange={(value) =>
                                    setCondition({ [key]: value })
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
