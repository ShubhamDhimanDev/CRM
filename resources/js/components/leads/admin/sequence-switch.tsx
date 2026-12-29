import { useForm } from '@inertiajs/react';
import { setActive } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/EmailSequenceController';
import InputError from '@/components/input-error';
import { Switch } from '@/components/ui/switch';

type Props = {
    sequence: { id: number; name: string; isActive: boolean };
    /** While the form next to it has changes that are not saved. */
    isDisabled?: boolean;
};

/** Switches a sequence on for deals from now on, or off for all. */
export function SequenceSwitch({ sequence, isDisabled = false }: Props) {
    const form = useForm({});
    const errorId = `sequence-${sequence.id}-active-error`;
    const error = Object.values<string | undefined>(form.errors)[0];

    function toggle(active: boolean) {
        form.transform(() => ({ active }));
        form.submit(setActive(sequence.id), {
            preserveScroll: true,
            preserveState: true,
        });
    }

    return (
        <div className="grid justify-items-end gap-1">
            <div className="flex items-center gap-2">
                <span
                    className="text-sm text-muted-foreground"
                    aria-hidden="true"
                >
                    {sequence.isActive ? 'On' : 'Off'}
                </span>
                <Switch
                    checked={sequence.isActive}
                    onCheckedChange={toggle}
                    disabled={isDisabled || form.processing}
                    aria-label={`Send ${sequence.name}`}
                    aria-describedby={errorId}
                />
            </div>
            <InputError id={errorId} role="alert" message={error} />
        </div>
    );
}
