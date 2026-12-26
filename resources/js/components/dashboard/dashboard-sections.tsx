import type { ComponentType } from 'react';
import { SalesDashboard } from '@/components/reporting/sales-dashboard';
import type { RecordPanel } from '@/types';

type SectionComponent = ComponentType<Record<string, unknown>>;

/**
 * The frontend side of the server's dashboard registry: a module that
 * registers a section there adds its component here under the same name. A
 * section without a component here is left out. The props come from the
 * module's own server code.
 */
const components: Record<string, SectionComponent> = {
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
                className="space-y-4"
            >
                <h2
                    id={`section-${section.key}`}
                    className="text-lg font-medium"
                >
                    {section.label}
                </h2>
                <Component {...section.props} />
            </section>
        );
    });
}
