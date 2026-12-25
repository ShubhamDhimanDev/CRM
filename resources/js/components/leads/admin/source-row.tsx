import { Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    archive,
    edit,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/LeadSourceController';
import { ConfirmActionDialog } from '@/components/admin/confirm-action-dialog';
import { RowActions } from '@/components/admin/row-actions';
import { SourceSwitch } from '@/components/leads/admin/source-switch';
import { Badge } from '@/components/ui/badge';
import type { LeadSourceSummary } from '@/types';

type Props = {
    source: LeadSourceSummary;
    /** Archiving takes this row away, and the focus with it. */
    onArchived: () => void;
};

/** One lead source with its switch and changes. */
export function SourceRow({ source, onArchived }: Props) {
    const [isArchiving, setIsArchiving] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const details = [
        source.typeLabel,
        source.pipeline ?? 'Default pipeline',
        ...(source.isBuiltIn
            ? []
            : [`${source.fields} ${source.fields === 1 ? 'field' : 'fields'}`]),
    ];

    return (
        <li className="flex items-center gap-2 rounded-lg border p-3">
            <div className="min-w-0 flex-1">
                <Link
                    href={edit(source.id)}
                    className="font-medium break-words underline-offset-4 hover:underline"
                >
                    {source.name}
                </Link>
                <p className="text-sm text-muted-foreground">
                    {details.join(' · ')}
                </p>
            </div>
            {source.isBuiltIn ? (
                <Badge variant="secondary">Always on</Badge>
            ) : (
                <SourceSwitch source={source} />
            )}
            <RowActions
                label={`Actions for ${source.name}`}
                actions={[
                    {
                        label: 'Edit',
                        onSelect: () => router.visit(edit(source.id)),
                    },
                    ...(source.isBuiltIn
                        ? []
                        : [
                              {
                                  label: 'Archive',
                                  isDestructive: true,
                                  onSelect: () => setIsArchiving(true),
                              },
                          ]),
                ]}
                triggerRef={menuButton}
            />

            {isArchiving && (
                <ConfirmActionDialog
                    title={`Archive ${source.name}?`}
                    description="It takes no more leads, and a website that shows its form stops showing it. Leads it brought in stay. You can restore it later."
                    submitLabel="Archive source"
                    action={archive(source.id)}
                    errorKey="source"
                    onClose={() => setIsArchiving(false)}
                    onReturnFocus={() =>
                        menuButton.current
                            ? menuButton.current.focus()
                            : onArchived()
                    }
                />
            )}
        </li>
    );
}
