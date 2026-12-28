import {
    all,
    index,
} from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import Heading from '@/components/heading';
import { PillNav } from '@/components/pill-nav';
import { NewTaskButton } from '@/components/tasks/new-task-button';

const pages = {
    mine: { title: 'My tasks', href: index() },
    all: { title: 'All tasks', href: all() },
};

type Props = {
    current: keyof typeof pages;
    description: string;
    canCreate: boolean;
};

/** The heading of the tasks pages, with links between them. */
export function TasksHeader({ current, description, canCreate }: Props) {
    return (
        <div className="space-y-4">
            <div className="page-header">
                <Heading title="Tasks" description={description} />
                {canCreate && <NewTaskButton />}
            </div>
            <PillNav
                label="Tasks"
                items={Object.values(pages)}
                current={pages[current].href}
            />
        </div>
    );
}
