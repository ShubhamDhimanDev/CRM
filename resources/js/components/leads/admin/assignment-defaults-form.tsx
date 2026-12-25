import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { updateDefaults } from '@/actions/App/Modules/Leads/Http/Controllers/Admin/AssignmentRuleController';
import { SelectField } from '@/components/admin/select-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { optionsWith } from '@/lib/assignment-options';
import type { AssignmentChoices, AssignmentDefaults } from '@/types';

type Props = { defaults: AssignmentDefaults; choices: AssignmentChoices };

/** Who gets a lead that no assignment rule matches. */
export function AssignmentDefaultsForm({ defaults, choices }: Props) {
    const form = useForm({
        default_owner_id: defaults.ownerId,
        default_team_id: defaults.teamId,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(updateDefaults(), { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="space-y-6">
            <SelectField
                id="default-owner"
                label="Owner"
                options={optionsWith(
                    choices.people,
                    defaults.ownerId ? [defaults.ownerId] : [],
                    'deactivated',
                )}
                value={form.data.default_owner_id}
                onChange={(ownerId) =>
                    form.setData('default_owner_id', ownerId)
                }
                emptyLabel="Nobody"
                error={form.errors.default_owner_id}
            />
            <SelectField
                id="default-team"
                label="Team"
                description="With a team and no owner, the lead waits unassigned in that team."
                options={optionsWith(
                    choices.teams,
                    defaults.teamId ? [defaults.teamId] : [],
                )}
                value={form.data.default_team_id}
                onChange={(teamId) => form.setData('default_team_id', teamId)}
                emptyLabel="The owner's own team"
                error={form.errors.default_team_id}
            />
            <SettingsFormFooter processing={form.processing} />
        </form>
    );
}
