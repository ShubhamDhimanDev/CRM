import { Link } from '@inertiajs/react';
import { ArrowUpRight, Check, ListChecks } from 'lucide-react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { CardRow } from '@/components/card-row';
import { SectionHeader } from '@/components/dashboard/section-header';
import { EmptyState } from '@/components/empty-state';
import { FilterPills } from '@/components/filter-pills';
import { PersonAvatar } from '@/components/person-avatar';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useCompleteTask } from '@/hooks/use-complete-task';
import { formatTime } from '@/lib/format-time';
import { formatDay } from '@/lib/list-filters';
import { cn } from '@/lib/utils';
import type { DayTasksProps, SectionHeading, Task } from '@/types';

type Shown = 'all' | 'overdue' | 'today';

/** What the user has to do by the end of today, the most urgent first. */
export function DayTasks({
    heading,
    overdueTotal,
    todayTotal,
    tasks,
}: DayTasksProps & { heading: SectionHeading }) {
    const [filter, setFilter] = useState<Shown>('all');
    const content = useRef<HTMLDivElement>(null);
    const total = overdueTotal + todayTotal;
    const hasBoth = overdueTotal > 0 && todayTotal > 0;
    const chosen = hasBoth ? filter : 'all';
    const shown = tasks.filter(
        ({ isOverdue }) =>
            chosen === 'all' || isOverdue === (chosen === 'overdue'),
    );

    return (
        <div ref={content} tabIndex={-1} className="outline-none">
            <SectionHeader
                heading={heading}
                count={{
                    value: total,
                    label: total === 1 ? 'task' : 'tasks',
                    href: index.url(),
                }}
            >
                {hasBoth && (
                    <FilterPills
                        label="Which tasks to show"
                        value={chosen}
                        onChange={setFilter}
                        options={[
                            { value: 'all', label: 'All' },
                            {
                                value: 'overdue',
                                label: `Overdue (${overdueTotal})`,
                            },
                            {
                                value: 'today',
                                label: `Due today (${todayTotal})`,
                            },
                        ]}
                    />
                )}
            </SectionHeader>
            {shown.length === 0 ? (
                <EmptyState
                    title="Nothing left to do today"
                    description="Tasks that are due today or overdue appear here."
                />
            ) : (
                <CardRow key={chosen} label={heading.label}>
                    {shown.map((task, position) => (
                        <DayTaskCard
                            key={task.id}
                            task={task}
                            isFirst={position === 0}
                            // The button that had the focus goes with its card.
                            onCompleted={() => content.current?.focus()}
                        />
                    ))}
                </CardRow>
            )}
        </div>
    );
}

function DayTaskCard({
    task,
    isFirst,
    onCompleted,
}: {
    task: Task;
    isFirst: boolean;
    onCompleted: () => void;
}) {
    const { isCompleting, completeTask } = useCompleteTask(task, onCompleted, [
        'sections',
        'notifications',
    ]);
    const { record } = task;
    const about = task.contact ?? record?.title ?? null;
    const small = isFirst
        ? 'text-brand-accent-foreground'
        : 'text-muted-foreground';

    return (
        <li
            className={cn(
                'flex w-80 max-w-[86vw] shrink-0 lift snap-start flex-col panel p-5',
                isFirst && 'bg-brand-accent text-brand-accent-foreground',
            )}
        >
            <div className="flex items-center gap-3">
                {about ? (
                    <PersonAvatar name={about} className="size-11" />
                ) : (
                    <span
                        aria-hidden="true"
                        className="flex size-11 shrink-0 items-center justify-center rounded-full bg-well text-foreground"
                    >
                        <ListChecks className="size-5" />
                    </span>
                )}
                <div className="min-w-0 flex-1 text-sm leading-tight">
                    <p className="truncate font-medium">
                        {about ?? 'No contact'}
                    </p>
                    {record?.title && record.title !== about && (
                        <p className={cn('mt-0.5 truncate text-xs', small)}>
                            {record.title}
                        </p>
                    )}
                </div>
                {record?.url && (
                    <Link
                        href={record.url}
                        aria-label={`Open ${record.title}`}
                        className="flex size-10 shrink-0 items-center justify-center rounded-full border bg-card text-card-foreground outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        <ArrowUpRight aria-hidden="true" className="size-4" />
                    </Link>
                )}
            </div>
            <h3 className="mt-6 line-clamp-2 min-h-14 text-xl leading-7 font-normal break-words">
                {task.title}
            </h3>
            <p className={cn('mt-1 flex items-center gap-2 text-sm', small)}>
                {task.isOverdue && (
                    <span className="rounded-full bg-status-bad-soft px-2.5 py-0.5 text-xs font-medium text-status-bad-text">
                        Overdue
                    </span>
                )}
                {task.dueAt && task.dueDate && (
                    <time dateTime={task.dueAt}>
                        {task.isOverdue || !task.dueTime
                            ? formatDay(task.dueDate)
                            : 'Today'}
                        {task.dueTime && ` at ${formatTime(task.dueTime)}`}
                    </time>
                )}
            </p>
            <div className="mt-auto flex items-center gap-2 pt-5">
                <span className="flex h-11 min-w-0 flex-1 items-center gap-2 rounded-full bg-card px-4 text-sm text-card-foreground ring-1 ring-border">
                    <span
                        aria-hidden="true"
                        className={cn(
                            'size-2.5 shrink-0 rounded-full',
                            task.isOverdue
                                ? 'bg-status-urgent'
                                : 'bg-status-good',
                        )}
                    />
                    <span className="truncate">{task.typeLabel}</span>
                </span>
                {task.canComplete && (
                    <Button
                        className={cn(
                            'h-11',
                            isFirst &&
                                'bg-topbar text-topbar-foreground hover:bg-topbar/80',
                        )}
                        aria-label={`Complete ${task.title}`}
                        disabled={isCompleting}
                        onClick={completeTask}
                    >
                        {isCompleting ? (
                            <Spinner />
                        ) : (
                            <Check aria-hidden="true" />
                        )}
                        Complete
                    </Button>
                )}
            </div>
        </li>
    );
}
