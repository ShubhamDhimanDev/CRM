import { Head } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Communications/Http/Controllers/Admin/TemplateController';
import { TemplateRow } from '@/components/communications/admin/template-row';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { TemplatesPageProps } from '@/types';

/** The texts of the messages to customers (DES-0008, #53). */
export default function TemplatesAdmin({ modules }: TemplatesPageProps) {
    useAdminBreadcrumbs('Message templates', index());

    return (
        <>
            <Head title="Message templates" />
            <Heading
                variant="small"
                title="Message templates"
                description="What the CRM writes to customers. A message that is switched off is not sent, neither by hand nor by a rule."
            />
            {modules.length === 0 ? (
                <EmptyState
                    title="There are no templates"
                    description="The modules that write to customers are switched off."
                />
            ) : (
                modules.map(({ module, templates }) => (
                    <section key={module} className="space-y-2">
                        <h3 className="text-sm font-medium">{module}</h3>
                        <ul className="space-y-2">
                            {templates.map((template) => (
                                <TemplateRow
                                    key={`${template.key}:${template.channel}`}
                                    template={template}
                                />
                            ))}
                        </ul>
                    </section>
                ))
            )}
        </>
    );
}
