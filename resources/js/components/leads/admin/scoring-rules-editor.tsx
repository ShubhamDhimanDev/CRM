import { Plus, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import InputError from '@/components/input-error';
import { OptionChecklist } from '@/components/option-checklist';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { errorWithin, fieldError } from '@/lib/form-errors';
import type {
    ListOption,
    ScoringChoices,
    ScoringRule,
    ScoringRuleKind,
} from '@/types';

const RULES_MAX = 50;

/** In the select, a field is `field:<key>`; the other kinds are themselves. */
const FIELD = 'field:';

export type EditedScoringRule = Omit<ScoringRule, 'at_least' | 'points'> & {
    /** Stays with the rule while others are removed. */
    id: number;
    at_least: string;
    points: string;
};

type Props = {
    rules: EditedScoringRule[];
    choices: ScoringChoices;
    errors: object;
    onChange: (rules: EditedScoringRule[]) => void;
};

/** What gives a lead points; the points of all that fit are added up. */
export function ScoringRulesEditor({
    rules,
    choices,
    errors,
    onChange,
}: Props) {
    const added = useRef<number | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (added.current !== null) {
            document.getElementById(`rule-${added.current}-subject`)?.focus();
            added.current = null;
        }
    }, [rules]);

    function change(id: number, values: Partial<EditedScoringRule>) {
        onChange(
            rules.map((rule) =>
                rule.id === id ? { ...rule, ...values } : rule,
            ),
        );
    }

    function add() {
        const id = Math.max(0, ...rules.map((rule) => rule.id)) + 1;
        added.current = id;
        onChange([
            ...rules,
            {
                id,
                kind: 'channel',
                field: null,
                values: [],
                at_least: '',
                points: '10',
            },
        ]);
    }

    return (
        <section className="space-y-3" aria-labelledby="scoring-rules">
            <div className="space-y-1">
                <h3 id="scoring-rules" className="font-medium">
                    What gives points
                </h3>
                <p className="text-sm text-muted-foreground">
                    The points of everything that fits a lead are added up. Use
                    points below zero for what makes a lead less promising.
                </p>
            </div>
            {rules.length > 0 && (
                <ul className="divide-y panel">
                    {rules.map((rule, index) => (
                        <RuleRow
                            key={rule.id}
                            rule={rule}
                            number={index + 1}
                            choices={choices}
                            error={errorWithin(errors, `rules.${index}`)}
                            onChange={(values) => change(rule.id, values)}
                            onRemove={() => {
                                onChange(
                                    rules.filter(({ id }) => id !== rule.id),
                                );
                                addButton.current?.focus();
                            }}
                        />
                    ))}
                </ul>
            )}
            <InputError message={fieldError(errors, 'rules')} />
            <Button
                ref={addButton}
                type="button"
                variant="outline"
                size="sm"
                disabled={rules.length >= RULES_MAX}
                onClick={add}
            >
                <Plus aria-hidden="true" />
                Add rule
            </Button>
        </section>
    );
}

type RowProps = {
    rule: EditedScoringRule;
    number: number;
    choices: ScoringChoices;
    error?: string;
    onChange: (values: Partial<EditedScoringRule>) => void;
    onRemove: () => void;
};

function RuleRow({
    rule,
    number,
    choices,
    error,
    onChange,
    onRemove,
}: RowProps) {
    const id = `rule-${rule.id}`;
    const field = choices.fields.find(({ key }) => key === rule.field);
    const isGoneField = rule.kind === 'field' && !field;
    const isNumber = field ? field.isNumber : isGoneField && !!rule.at_least;
    const subject = rule.kind === 'field' ? `${FIELD}${rule.field}` : rule.kind;
    const options: Record<ScoringRuleKind, ListOption[]> = {
        channel: choices.channels,
        source: choices.sources,
        response: choices.responses,
        field: field?.options ?? [],
    };
    // What was archived or removed since stays in the list while it is chosen.
    const shown = [
        ...options[rule.kind],
        ...rule.values
            .filter(
                (value) =>
                    !options[rule.kind].some(
                        (option) => option.value === value,
                    ),
            )
            .map((value) => ({ value, label: `${value} (gone)` })),
    ];

    return (
        <li className="space-y-3 p-4">
            <div className="flex flex-wrap items-center gap-2">
                <Select
                    value={subject}
                    onValueChange={(chosen) =>
                        onChange({
                            ...(chosen.startsWith(FIELD)
                                ? {
                                      kind: 'field',
                                      field: chosen.slice(FIELD.length),
                                  }
                                : {
                                      kind: chosen as ScoringRuleKind,
                                      field: null,
                                  }),
                            values: [],
                            at_least: '',
                        })
                    }
                >
                    <SelectTrigger
                        id={`${id}-subject`}
                        aria-label={`What rule ${number} looks at`}
                        aria-describedby={`${id}-error`}
                        aria-invalid={error ? true : undefined}
                        className="min-w-0 flex-1 basis-48"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="channel">Channel</SelectItem>
                        <SelectItem value="source">Source</SelectItem>
                        <SelectItem value="response">
                            The customer responds
                        </SelectItem>
                        {choices.fields.map(({ key, label }) => (
                            <SelectItem key={key} value={`${FIELD}${key}`}>
                                {label}
                            </SelectItem>
                        ))}
                        {isGoneField && (
                            <SelectItem value={subject}>
                                {rule.field} (gone)
                            </SelectItem>
                        )}
                    </SelectContent>
                </Select>
                <label className="flex items-center gap-2 text-sm">
                    <Input
                        type="number"
                        inputMode="numeric"
                        min={-100}
                        max={100}
                        aria-label={`Points of rule ${number}`}
                        value={rule.points}
                        onChange={(event) =>
                            onChange({ points: event.target.value })
                        }
                        className="w-20"
                        required
                    />
                    points
                </label>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-8"
                    aria-label={`Remove rule ${number}`}
                    onClick={onRemove}
                >
                    <X aria-hidden="true" />
                </Button>
            </div>
            {isNumber ? (
                <label className="flex items-center gap-2 text-sm">
                    when it is
                    <Input
                        type="number"
                        step="any"
                        value={rule.at_least}
                        onChange={(event) =>
                            onChange({ at_least: event.target.value })
                        }
                        className="w-24"
                        required
                    />
                    or more
                </label>
            ) : (
                <OptionChecklist
                    options={shown}
                    label={`One of these gives the points of rule ${number}`}
                    value={rule.values}
                    onChange={(values) => onChange({ values })}
                    error={error}
                    describedBy={`${id}-error`}
                />
            )}
            <InputError id={`${id}-error`} message={error} />
        </li>
    );
}
