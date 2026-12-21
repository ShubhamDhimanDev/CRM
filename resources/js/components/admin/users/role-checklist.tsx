import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import type { AssignableRole } from '@/types';

type Props = {
    roles: AssignableRole[];
    /** The chosen role keys. */
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
};

/** The roles the signed-in user may hand out, as a group of checkboxes. */
export function RoleChecklist({ roles, value, onChange, error }: Props) {
    function toggle(name: string, isChosen: boolean) {
        onChange(
            isChosen
                ? [...value, name]
                : value.filter((chosen) => chosen !== name),
        );
    }

    return (
        <fieldset
            className="grid gap-2"
            aria-describedby={error ? 'roles-error' : undefined}
            data-invalid={error ? true : undefined}
        >
            <legend className="mb-2 text-sm font-medium">Roles</legend>
            {roles.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    There is no role you may assign.
                </p>
            ) : (
                <ul className="grid gap-2 sm:grid-cols-2">
                    {roles.map((role) => (
                        <li key={role.name}>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={value.includes(role.name)}
                                    onCheckedChange={(checked) =>
                                        toggle(role.name, checked === true)
                                    }
                                />
                                {role.label}
                                {role.privileged && (
                                    <Badge variant="outline">
                                        Manages access
                                    </Badge>
                                )}
                            </label>
                        </li>
                    ))}
                </ul>
            )}
            <InputError id="roles-error" role="alert" message={error} />
        </fieldset>
    );
}
