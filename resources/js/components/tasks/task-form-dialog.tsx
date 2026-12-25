import { useForm, usePage } from '@inertiajs/react';
import {
    options as formOptions,
    store,
    update,
} from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RecordPicker } from '@/components/record-picker';
import type { PickedRecord } from '@/components/record-picker';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { useLoaded } from '@/hooks/use-loaded';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { Task, TaskFormOptions } from '@/types';

export type NewTaskValues = {
    title?: string;
    type?: string;
    dueDate?: string;
    record?: PickedRecord;
};

type Props = {
    /** The task to change; without it the form adds one. */
    task?: Task;
    /** What a new task starts with. */
    initial?: NewTaskValues;
    onClose: () => void;
    onSaved?: () => void;
    onReturnFocus: () => void;
};

type TaskFormValues = {
    title: string;
    type: string;
    description: string;
    due_date: string;
    due_time: string;
    owner_id: number;
    record: PickedRecord | null;
};

function linkedRecord(task: Task): PickedRecord | null {
    return (
        task.record && {
            type: task.record.type,
            id: task.record.id,
            title: task.record.title ?? 'Deleted record',
            detail: null,
        }
    );
}

/** Adds or changes a task. Dates and times are those of the install. */
export function TaskFormDialog({
    task,
    initial = {},
    onClose,
    onSaved,
    onReturnFocus,
}: Props) {
    const user = usePage().props.auth.user;
    const { data: options, hasFailed } =
        useLoaded<TaskFormOptions>(formOptions());
    const form = useForm<TaskFormValues>(
        task
            ? {
                  title: task.title,
                  type: task.type,
                  description: task.description ?? '',
                  due_date: task.dueDate ?? '',
                  due_time: task.dueTime ?? '',
                  owner_id: task.owner.id,
                  record: linkedRecord(task),
              }
            : {
                  title: initial.title ?? '',
                  type: initial.type ?? '',
                  description: '',
                  due_date: initial.dueDate ?? '',
                  due_time: '',
                  owner_id: user.id,
                  record: initial.record ?? null,
              },
    );
    const type = form.data.type || (options?.types.at(0)?.key ?? '');
    const typeError = fieldError(form.errors, 'type');
    const ownerError = fieldError(form.errors, 'owner_id');
    const dueDateError = fieldError(form.errors, 'due_date');
    const dueTimeError = fieldError(form.errors, 'due_time');
    const recordError =
        fieldError(form.errors, 'context_id') ??
        fieldError(form.errors, 'context_type');

    // A removed type or a deactivated owner stays until it is changed.
    const types = options?.types ?? [];
    const owners = options?.owners ?? [];
    const allTypes =
        task && !types.some(({ key }) => key === task.type)
            ? [...types, { key: task.type, label: task.typeLabel }]
            : types;
    const allOwners =
        task && !owners.some(({ id }) => id === task.owner.id)
            ? [...owners, task.owner]
            : owners;

    function submit() {
        form.transform(({ record, ...data }) => ({
            ...data,
            type,
            context_type: record?.type ?? null,
            context_id: record?.id ?? null,
        }));
        form.submit(task ? update(task.id) : store(), {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                onSaved?.();
            },
        });
    }

    return (
        <FormDialog
            title={task ? `Edit ${task.title}` : 'Add a task'}
            description="A task without a time is due at the end of its day."
            submitLabel={task ? 'Save' : 'Add task'}
            isProcessing={form.processing || !options}
            error={
                hasFailed
                    ? 'The form could not be loaded. Close it and try again.'
                    : fieldError(form.errors, 'task')
            }
            onSubmit={submit}
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="task-title"
                    label="Title"
                    error={form.errors.title}
                    className="sm:col-span-2"
                >
                    <Input
                        {...controlProps('task-title', form.errors.title)}
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={255}
                        required
                    />
                </FormField>
                {options ? (
                    <>
                        <FormField
                            id="task-type"
                            label="Type"
                            error={typeError}
                        >
                            <Select
                                value={type}
                                onValueChange={(value) =>
                                    form.setData('type', value)
                                }
                            >
                                <SelectTrigger
                                    {...controlProps('task-type', typeError)}
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Choose" />
                                </SelectTrigger>
                                <SelectContent>
                                    {allTypes.map(({ key, label }) => (
                                        <SelectItem key={key} value={key}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            id="task-owner"
                            label="Owner"
                            error={ownerError}
                        >
                            <Select
                                value={String(form.data.owner_id)}
                                onValueChange={(value) =>
                                    form.setData('owner_id', Number(value))
                                }
                            >
                                <SelectTrigger
                                    {...controlProps('task-owner', ownerError)}
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Choose" />
                                </SelectTrigger>
                                <SelectContent>
                                    {allOwners.map(({ id, name }) => (
                                        <SelectItem key={id} value={String(id)}>
                                            {name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                    </>
                ) : (
                    !hasFailed && (
                        <div
                            role="status"
                            className="grid gap-4 sm:col-span-2 sm:grid-cols-2"
                        >
                            <span className="sr-only">
                                Loading types and owners
                            </span>
                            <Skeleton className="h-9" />
                            <Skeleton className="h-9" />
                        </div>
                    )
                )}
                <FormField
                    id="task-due-date"
                    label="Due date"
                    error={dueDateError}
                >
                    <Input
                        {...controlProps('task-due-date', dueDateError)}
                        type="date"
                        min="2000-01-01"
                        max="2099-12-31"
                        value={form.data.due_date}
                        onChange={(event) =>
                            form.setData('due_date', event.target.value)
                        }
                    />
                </FormField>
                <FormField
                    id="task-due-time"
                    label="Time (optional)"
                    error={dueTimeError}
                >
                    <Input
                        {...controlProps('task-due-time', dueTimeError)}
                        type="time"
                        value={form.data.due_time}
                        onChange={(event) =>
                            form.setData('due_time', event.target.value)
                        }
                    />
                </FormField>
            </div>

            {options && (
                <FormField
                    id="task-record"
                    label="Linked to (optional)"
                    error={recordError}
                >
                    <RecordPicker
                        id="task-record"
                        types={options.recordTypes}
                        noun="record"
                        placeholder="Search by name, title, email or phone"
                        value={form.data.record}
                        onChange={(record) => form.setData('record', record)}
                        error={recordError}
                    />
                </FormField>
            )}

            <FormField
                id="task-description"
                label="Description (optional)"
                error={form.errors.description}
            >
                <Textarea
                    {...controlProps(
                        'task-description',
                        form.errors.description,
                    )}
                    value={form.data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    maxLength={10000}
                />
            </FormField>
        </FormDialog>
    );
}
