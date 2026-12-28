import { useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { store } from '@/actions/App/Modules/Activities/Http/Controllers/TaskController';
import { FormField } from '@/components/admin/form-field';
import InputError from '@/components/input-error';
import type { PickedRecord } from '@/components/record-picker';
import { TaskFormDialog } from '@/components/tasks/task-form-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { TaskTypeOption } from '@/types';

type Props = {
    record: PickedRecord;
    types: TaskTypeOption[];
    onAdded: () => void;
};

/**
 * Adds a task for the user about one record in a single line; "More
 * options" opens the full form with what was typed so far.
 */
export function QuickAddTask({ record, types, onAdded }: Props) {
    const user = usePage().props.auth.user;
    const [isFormOpen, setIsFormOpen] = useState(false);
    const moreButton = useRef<HTMLButtonElement>(null);
    const titleInput = useRef<HTMLInputElement>(null);
    const form = useForm({
        title: '',
        type: types.at(0)?.key ?? '',
        due_date: '',
    });
    const typeError = fieldError(form.errors, 'type');

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            owner_id: user.id,
            context_type: record.type,
            context_id: record.id,
        }));
        form.submit(store(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('title', 'due_date');
                titleInput.current?.focus();
                onAdded();
            },
        });
    }

    return (
        <>
            <form
                onSubmit={submit}
                autoComplete="off"
                className="@container space-y-3 panel p-4"
            >
                <div className="grid items-start gap-3 @md:grid-cols-2 @2xl:grid-cols-[minmax(0,1fr)_9rem_10rem]">
                    <FormField
                        id="quick-task-title"
                        label="New task"
                        error={form.errors.title}
                        className="@md:col-span-2 @2xl:col-span-1"
                    >
                        <Input
                            {...controlProps(
                                'quick-task-title',
                                form.errors.title,
                            )}
                            ref={titleInput}
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            maxLength={255}
                            required
                        />
                    </FormField>
                    <FormField
                        id="quick-task-type"
                        label="Type"
                        error={typeError}
                    >
                        <Select
                            value={form.data.type}
                            onValueChange={(type) => form.setData('type', type)}
                        >
                            <SelectTrigger
                                {...controlProps('quick-task-type', typeError)}
                                className="w-full"
                            >
                                <SelectValue placeholder="Choose" />
                            </SelectTrigger>
                            <SelectContent>
                                {types.map(({ key, label }) => (
                                    <SelectItem key={key} value={key}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        id="quick-task-due-date"
                        label="Due date"
                        error={form.errors.due_date}
                    >
                        <Input
                            {...controlProps(
                                'quick-task-due-date',
                                form.errors.due_date,
                            )}
                            type="date"
                            min="2000-01-01"
                            max="2099-12-31"
                            value={form.data.due_date}
                            onChange={(event) =>
                                form.setData('due_date', event.target.value)
                            }
                        />
                    </FormField>
                </div>
                <InputError
                    role="alert"
                    message={
                        fieldError(form.errors, 'context_id') ??
                        fieldError(form.errors, 'owner_id')
                    }
                />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing ? (
                            <Spinner />
                        ) : (
                            <Plus aria-hidden="true" />
                        )}
                        Add task
                    </Button>
                    <Button
                        ref={moreButton}
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setIsFormOpen(true)}
                    >
                        More options
                    </Button>
                </div>
            </form>
            {/* Outside the form: React passes a submit in a dialog on to it. */}
            {isFormOpen && (
                <TaskFormDialog
                    initial={{
                        title: form.data.title,
                        type: form.data.type,
                        dueDate: form.data.due_date,
                        record,
                    }}
                    onClose={() => setIsFormOpen(false)}
                    onSaved={() => {
                        form.reset('title', 'due_date');
                        onAdded();
                    }}
                    onReturnFocus={() => moreButton.current?.focus()}
                />
            )}
        </>
    );
}
