import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { index as logIndex } from '@/actions/App/Modules/Automation/Http/Controllers/Admin/LogController';
import { setActive } from '@/actions/App/Modules/Automation/Http/Controllers/Admin/RuleController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RuleDialog } from '@/components/automation/admin/rule-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { describeDetails, describeOffset } from '@/lib/automation-words';
import type { AutomationRuleSummary } from '@/types';

type Props = {
    rule: AutomationRuleSummary;
    timezone: string;
    canViewLog: boolean;
};

/** One rule: what starts it, what it does and when, and its switch. */
export function RuleCard({ rule, timezone, canViewLog }: Props) {
    const [dialog, setDialog] = useState<'edit' | 'off' | null>(null);
    const editButton = useRef<HTMLButtonElement>(null);
    const switchButton = useRef<HTMLButtonElement>(null);
    const form = useForm({});
    const headingId = `rule-${rule.id}`;
    const errorId = `${headingId}-error`;
    const error = Object.values<string | undefined>(form.errors)[0];
    const waiting = `${rule.waiting} ${rule.waiting === 1 ? 'step is' : 'steps are'} waiting`;

    function toggle(active: boolean) {
        form.transform(() => ({ active }));
        form.submit(setActive(rule.id), {
            preserveScroll: true,
            onSuccess: () => setDialog(null),
        });
    }

    return (
        <li>
            <article
                className="space-y-4 rounded-lg border p-4"
                aria-labelledby={headingId}
            >
                <div className="flex items-start justify-between gap-4">
                    <div className="min-w-0 space-y-1">
                        <h3 id={headingId} className="font-medium break-words">
                            {rule.name}
                        </h3>
                        {rule.description && (
                            <p className="text-sm break-words text-muted-foreground">
                                {rule.description}
                            </p>
                        )}
                    </div>
                    <Switch
                        ref={switchButton}
                        checked={rule.isActive}
                        onCheckedChange={(isActive) =>
                            !isActive && rule.waiting > 0
                                ? setDialog('off')
                                : toggle(isActive)
                        }
                        disabled={form.processing}
                        aria-label={`Use ${rule.name}`}
                        aria-describedby={errorId}
                    />
                </div>
                <InputError id={errorId} role="alert" message={error} />

                {(rule.switchedOffModules.length > 0 || !rule.isComplete) && (
                    <p className="rounded-md bg-muted p-3 text-sm">
                        {rule.isComplete
                            ? `Does nothing now, because this is switched off under Modules: ${rule.switchedOffModules.join(', ')}.`
                            : 'Uses something that is no longer installed, so it does not work and cannot be changed.'}
                    </p>
                )}

                <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
                    <dt className="text-muted-foreground">Starts when</dt>
                    <dd className="break-words">{rule.trigger}</dd>
                    {rule.conditions.length > 0 && (
                        <>
                            <dt className="text-muted-foreground">Only if</dt>
                            <dd className="break-words">
                                {rule.conditions.join(' · ')}
                            </dd>
                        </>
                    )}
                </dl>

                <ol
                    className="divide-y rounded-md border text-sm"
                    aria-label={`Steps of ${rule.name}`}
                >
                    {rule.steps.map((step) => (
                        <li key={step.key} className="space-y-1 p-3">
                            <p className="flex flex-wrap items-center gap-2 break-words">
                                {step.label}
                                {step.switchedOffModule && (
                                    <Badge variant="outline">
                                        {step.switchedOffModule} is switched off
                                    </Badge>
                                )}
                            </p>
                            <p className="break-words text-muted-foreground">
                                {describeOffset(step.offset)}
                                {step.details.length > 0 &&
                                    ` · ${describeDetails(step.details)}`}
                            </p>
                        </li>
                    ))}
                </ol>

                <div className="flex flex-wrap items-center gap-2">
                    {rule.isComplete && (
                        <Button
                            ref={editButton}
                            variant="outline"
                            size="sm"
                            onClick={() => setDialog('edit')}
                        >
                            Edit
                            <span className="sr-only"> {rule.name}</span>
                        </Button>
                    )}
                    {canViewLog && (
                        <Button variant="ghost" size="sm" asChild>
                            <Link
                                href={logIndex({
                                    query: {
                                        rule: rule.id,
                                        ...(rule.waiting > 0 && {
                                            show: 'waiting',
                                        }),
                                    },
                                })}
                            >
                                {rule.waiting > 0 ? waiting : 'What it did'}
                                <span className="sr-only"> ({rule.name})</span>
                            </Link>
                        </Button>
                    )}
                </div>
            </article>

            {dialog === 'edit' && (
                <RuleDialog
                    rule={rule}
                    timezone={timezone}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}
            {dialog === 'off' && (
                <FormDialog
                    title={`Switch off ${rule.name}?`}
                    description={`${waiting}. They are cancelled for good: switching the rule on again does not bring them back.`}
                    submitLabel="Switch off"
                    isDestructive
                    isProcessing={form.processing}
                    error={error}
                    onSubmit={() => toggle(false)}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => switchButton.current?.focus()}
                />
            )}
        </li>
    );
}
