import { useForm } from '@inertiajs/react';
import { setActive } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import InputError from '@/components/input-error';
import { Switch } from '@/components/ui/switch';
import { fieldError } from '@/lib/form-errors';

type Props = { source: { id: number; name: string; isActive: boolean } };

/**
 * Switches a source on or off. The server refuses to switch on a form that
 * lacks fields; the reason shows below the switch.
 */
export function SourceSwitch({ source }: Props) {
    const form = useForm({ active: source.isActive });
    const errorId = `source-${source.id}-active-error`;
    const error =
        fieldError(form.errors, 'field_map') ??
        fieldError(form.errors, 'source') ??
        form.errors.active;

    function toggle(active: boolean) {
        form.transform(() => ({ active }));
        form.submit(setActive(source.id), { preserveScroll: true });
    }

    return (
        <div className="grid justify-items-end gap-1">
            <div className="flex items-center gap-2">
                <span
                    className="text-sm text-muted-foreground"
                    aria-hidden="true"
                >
                    {source.isActive ? 'On' : 'Off'}
                </span>
                <Switch
                    checked={source.isActive}
                    onCheckedChange={toggle}
                    disabled={form.processing}
                    aria-label={`${source.name} takes leads`}
                    aria-describedby={errorId}
                    aria-invalid={error ? true : undefined}
                />
            </div>
            <InputError id={errorId} role="alert" message={error} />
        </div>
    );
}
