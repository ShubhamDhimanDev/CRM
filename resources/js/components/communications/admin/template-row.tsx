import { Link, useForm } from '@inertiajs/react';
import {
    edit,
    setActive,
} from '@/actions/App/Modules/Communications/Http/Controllers/Admin/TemplateController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import type { TemplateSummary } from '@/types';

/** One message to customers with its switch. */
export function TemplateRow({ template }: { template: TemplateSummary }) {
    const form = useForm({});
    const address = { template: template.key, channel: template.channel };
    const name = `${template.label} (${template.channelLabel})`;
    const errorId = `template-${template.key}-${template.channel}-error`;
    const error = Object.values<string | undefined>(form.errors)[0];

    function toggle(active: boolean) {
        form.transform(() => ({ active }));
        form.submit(setActive(address), { preserveScroll: true });
    }

    return (
        <li className="flex items-center gap-4 rounded-lg border p-3">
            <div className="min-w-0 flex-1 space-y-1">
                <p className="flex flex-wrap items-center gap-2">
                    <Link
                        href={edit(address)}
                        className="font-medium break-words underline-offset-4 hover:underline"
                    >
                        {template.label}
                    </Link>
                    <Badge variant="outline">{template.channelLabel}</Badge>
                </p>
                <p className="text-sm break-words text-muted-foreground">
                    {template.hasText
                        ? (template.subject ?? 'No subject')
                        : 'No text yet, so it is not sent'}
                </p>
                <InputError id={errorId} role="alert" message={error} />
            </div>
            {template.hasText && (
                <div className="flex items-center gap-2">
                    <span
                        className="text-sm text-muted-foreground"
                        aria-hidden="true"
                    >
                        {template.isActive ? 'On' : 'Off'}
                    </span>
                    <Switch
                        checked={template.isActive}
                        onCheckedChange={toggle}
                        disabled={form.processing}
                        aria-label={`Send ${name}`}
                        aria-describedby={errorId}
                    />
                </div>
            )}
        </li>
    );
}
