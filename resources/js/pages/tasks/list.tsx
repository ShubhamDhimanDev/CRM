import { Head } from '@inertiajs/react';
import {
    all,
    index,
} from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import type { CellRenderers } from '@/components/data-table/data-table';
import { ListView } from '@/components/data-table/list-view';
import { TaskOpener } from '@/components/tasks/task-opener';
import { TasksHeader } from '@/components/tasks/tasks-header';
import type { ListRow, TaskListPageProps } from '@/types';

/** The title opens the task in a dialog. */
const renderers: CellRenderers<ListRow> = {
    title: ({ id, cells }) => (
        <TaskOpener
            id={id}
            title={typeof cells.title === 'string' ? cells.title : ''}
        />
    ),
};

export default function TaskList({ can, ...list }: TaskListPageProps) {
    return (
        <>
            <Head title="All tasks" />
            <div className="w-full space-y-6 px-4 py-5 md:px-6">
                <TasksHeader
                    current="all"
                    description="Every task you can see. Closed ones are left out until you change the filters."
                    canCreate={can.create}
                />

                <ListView
                    {...list}
                    url={all.url()}
                    recordsLabel="tasks"
                    renderers={renderers}
                />
            </div>
        </>
    );
}

TaskList.layout = {
    breadcrumbs: [
        { title: 'Tasks', href: index() },
        { title: 'All tasks', href: all() },
    ],
};
