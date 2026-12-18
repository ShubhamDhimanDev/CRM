import { useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/ModuleController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import { fieldError } from '@/lib/form-errors';
import { iconFor } from '@/lib/icons';
import type { ModuleDependencyKind, ModuleSummary } from '@/types';

const DEPENDENCY_LABELS: Record<ModuleDependencyKind, string> = {
    hard: 'Needs',
    guarded: 'Works with',
    event: 'Reacts to',
};

/**
 * One module on the admin modules page with its on/off switch. A switch
 * the server would refuse (core module, hard dependency) is disabled and
 * says why; the server checks again on save.
 */
export function ModuleRow({ module }: { module: ModuleSummary }) {
    const form = useForm({ enabled: module.enabled });
    const Icon = iconFor(module.icon);
    const switchId = `module-${module.key}`;
    const reasonId = `${switchId}-reason`;
    const errorId = `${switchId}-error`;
    const moduleError = fieldError(form.errors, 'module');
    const isBlocked = module.blockedReason !== null;

    function toggle(enabled: boolean) {
        form.transform(() => ({ enabled }));
        form.submit(update(module.key), { preserveScroll: true });
    }

    return (
        <li className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="flex min-w-0 gap-3">
                <Icon
                    className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <label htmlFor={switchId} className="font-medium">
                            {module.label}
                        </label>
                        {module.isCore && (
                            <Badge variant="secondary">Core</Badge>
                        )}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {module.description}
                    </p>
                    {module.dependencies.length > 0 && (
                        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            {module.dependencies.map((dependency) => (
                                <li key={dependency.key}>
                                    {DEPENDENCY_LABELS[dependency.kind]}{' '}
                                    <span className="font-medium text-foreground">
                                        {dependency.label}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {isBlocked && (
                        <p
                            id={reasonId}
                            className="text-sm text-muted-foreground"
                        >
                            {module.blockedReason}
                        </p>
                    )}
                    <InputError id={errorId} message={moduleError} />
                </div>
            </div>

            <div className="flex items-center gap-2 sm:pt-0.5">
                <span
                    className="text-sm text-muted-foreground"
                    aria-hidden="true"
                >
                    {module.enabled ? 'On' : 'Off'}
                </span>
                <Switch
                    id={switchId}
                    checked={module.enabled}
                    onCheckedChange={toggle}
                    disabled={isBlocked || form.processing}
                    aria-describedby={
                        isBlocked ? `${reasonId} ${errorId}` : errorId
                    }
                    aria-invalid={moduleError ? true : undefined}
                />
            </div>
        </li>
    );
}
