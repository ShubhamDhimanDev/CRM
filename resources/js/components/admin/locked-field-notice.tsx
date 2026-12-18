import { Lock } from 'lucide-react';

/**
 * Why a setting is read-only once amounts are stored (DES-0002 P9). The
 * server guard refuses the change anyway; this only explains it.
 */
export function LockedFieldNotice({ id }: { id?: string }) {
    return (
        <p
            id={id}
            className="flex items-start gap-2 text-sm text-muted-foreground"
        >
            <Lock className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>
                This can no longer be changed because amounts have already been
                recorded.
            </span>
        </p>
    );
}
