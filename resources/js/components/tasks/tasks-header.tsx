import { Link } from '@inertiajs/react';
import {
    all,
    index,
} from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import Heading from '@/components/heading';
import { NewTaskButton } from '@/components/tasks/new-task-button';
import { cn } from '@/lib/utils';

const pages = [
    { key: 'mine', label: 'My tasks', href: index() },
    { key: 'all', label: 'All tasks', href: all() },
] as const;

type Props = {
    current: (typeof pages)[number]['key'];
    description: string;
    canCreate: boolean;
};

/** The heading of the tasks pages, with links between them. */
export function TasksHeader({ current, description, canCreate }: Props) {
    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading title="Tasks" description={description} />
                {canCreate && <NewTaskButton />}
            </div>
            <nav aria-label="Tasks" className="flex gap-4 border-b text-sm">
                {pages.map(({ key, label, href }) => (
                    <Link
                        key={key}
                        href={href}
                        aria-current={key === current ? 'page' : undefined}
                        className={cn(
                            '-mb-px border-b-2 px-1 pb-2',
                            key === current
                                ? 'border-primary font-medium'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {label}
                    </Link>
                ))}
            </nav>
        </div>
    );
}
