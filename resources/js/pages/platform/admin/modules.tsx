import { Head } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/ModuleController';
import { ModuleRow } from '@/components/admin/module-row';
import Heading from '@/components/heading';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { ModuleSummary } from '@/types';

type Props = {
    modules: ModuleSummary[];
};

export default function Modules({ modules }: Props) {
    useAdminBreadcrumbs('Modules', index());

    return (
        <>
            <Head title="Modules" />
            <Heading
                variant="small"
                title="Modules"
                description="Switch optional modules on or off. Switching a module off hides its pages and keeps its data."
            />

            <ul className="space-y-3">
                {modules.map((module) => (
                    <ModuleRow key={module.key} module={module} />
                ))}
            </ul>
        </>
    );
}
