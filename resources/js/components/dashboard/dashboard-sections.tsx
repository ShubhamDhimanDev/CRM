import type { ComponentType } from 'react';
import { NewLeads } from '@/components/leads/new-leads';
import { SalesDashboard } from '@/components/reporting/sales-dashboard';
import { DayTasks } from '@/components/tasks/day-tasks';
import type { RecordPanel } from '@/types';

type SectionComponent = ComponentType<Record<string, unknown>>;

/**
 * The frontend side of the server's dashboard registry: a module that
 * registers a section there adds its component here under the same name. A
 * section without a component here is left out. Each component shows the
 * section's `heading` itself, with its own count and filters next to it. The props come from the
 * module's own server code.
 */
const components: Record<string, SectionComponent> = {
    'leads/new-leads': NewLeads as unknown as SectionComponent,
    'tasks/day-tasks': DayTasks as unknown as SectionComponent,
    'reporting/sales-dashboard': SalesDashboard as unknown as SectionComponent,
};

export function DashboardSections({ sections }: { sections: RecordPanel[] }) {
    return sections.map((section) => {
        const Component = components[section.component] as
            | SectionComponent
            | undefined;

        if (!Component) {
            return null;
        }

        return (
            <section
                key={section.key}
                aria-labelledby={`section-${section.key}`}
                className="min-w-0"
            >
                <Component
                    {...section.props}
                    heading={{
                        id: `section-${section.key}`,
                        label: section.label,
                    }}
                />
            </section>
        );
    });
}
