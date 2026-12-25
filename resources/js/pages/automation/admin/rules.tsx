import { Head } from '@inertiajs/react';
import { index } from '@/actions/App/Modules/Automation/Http/Controllers/Admin/RuleController';
import { RuleCard } from '@/components/automation/admin/rule-card';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { AutomationRulesPageProps } from '@/types';

/** The rules that work on their own (DES-0008 "Admin and permissions"). */
export default function AutomationRulesAdmin({
    rules,
    timezone,
    canViewLog,
}: AutomationRulesPageProps) {
    useAdminBreadcrumbs('Automation rules', index());

    return (
        <>
            <Head title="Automation rules" />
            <Heading
                variant="small"
                title="Automation rules"
                description="What the CRM does on its own, such as reminding customers. A rule counts from the moment it is switched on, not for what happened before."
            />
            {rules.length === 0 ? (
                <EmptyState
                    title="There are no rules yet"
                    description="They come with the pack of your industry."
                />
            ) : (
                <ul className="space-y-4" aria-label="Automation rules">
                    {rules.map((rule) => (
                        <RuleCard
                            key={rule.id}
                            rule={rule}
                            timezone={timezone}
                            canViewLog={canViewLog}
                        />
                    ))}
                </ul>
            )}
        </>
    );
}
