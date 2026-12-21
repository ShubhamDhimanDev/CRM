import { Check, Minus } from 'lucide-react';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { PermissionGrant, PermissionRow, VisibilityScope } from '@/types';

const NONE = 'none';

const scopeLabels: Record<VisibilityScope, string> = {
    own: 'Own',
    team: 'Team',
    all: 'All',
};

function isScope(value: unknown): value is VisibilityScope {
    return value === 'own' || value === 'team' || value === 'all';
}

/** What a role may do, as text or as a tick. */
export function PermissionValue({ value }: { value: PermissionGrant }) {
    if (isScope(value)) {
        return scopeLabels[value];
    }

    return value ? (
        <>
            <Check className="mx-auto size-4" aria-hidden="true" />
            <span className="sr-only">Allowed</span>
        </>
    ) : (
        <>
            <Minus
                className="mx-auto size-4 text-muted-foreground"
                aria-hidden="true"
            />
            <span className="sr-only">Not allowed</span>
        </>
    );
}

/** A checkbox, or for a permission with scopes a choice of none to all. */
export function PermissionControl({
    permission,
    roleLabel,
    value,
    onChange,
}: {
    permission: PermissionRow;
    roleLabel: string;
    value: PermissionGrant;
    onChange: (value: PermissionGrant) => void;
}) {
    const label = `${permission.label} for ${roleLabel}`;

    if (permission.scopes === null) {
        return (
            <Checkbox
                aria-label={label}
                className="mx-auto"
                checked={value === true}
                onCheckedChange={(checked) => onChange(checked === true)}
            />
        );
    }

    return (
        <Select
            value={isScope(value) ? value : NONE}
            onValueChange={(chosen) =>
                onChange(isScope(chosen) ? chosen : null)
            }
        >
            <SelectTrigger size="sm" className="mx-auto" aria-label={label}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>None</SelectItem>
                {permission.scopes.map((scope) => (
                    <SelectItem key={scope} value={scope}>
                        {scopeLabels[scope]}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
