import { useForm } from '@inertiajs/react';
import type { RouteDefinition } from '@/wayfinder';
import { Button } from '@/components/ui/button';

type Props = {
    label: string;
    action: RouteDefinition<'post'>;
    /** Restoring takes this row away, and the focus with it. */
    onRestored: () => void;
};

/** An archived item in an admin list, which can only be restored. */
export function ArchivedRow({ label, action, onRestored }: Props) {
    const form = useForm({});

    return (
        <li className="flex items-center justify-between gap-2 rounded-lg border border-dashed p-3 text-sm">
            <span className="min-w-0 break-words text-muted-foreground">
                {label}
            </span>
            <Button
                variant="outline"
                size="sm"
                disabled={form.processing}
                onClick={() =>
                    form.submit(action, {
                        preserveScroll: true,
                        onSuccess: onRestored,
                    })
                }
            >
                Restore<span className="sr-only"> {label}</span>
            </Button>
        </li>
    );
}
