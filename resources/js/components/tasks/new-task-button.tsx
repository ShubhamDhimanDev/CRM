import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { TaskFormDialog } from '@/components/tasks/task-form-dialog';
import { Button } from '@/components/ui/button';

/** Opens the form for a new task; show it to users who may add tasks. */
export function NewTaskButton() {
    const [isOpen, setIsOpen] = useState(false);
    const button = useRef<HTMLButtonElement>(null);

    return (
        <>
            <Button ref={button} onClick={() => setIsOpen(true)}>
                <Plus aria-hidden="true" />
                Add task
            </Button>
            {isOpen && (
                <TaskFormDialog
                    onClose={() => setIsOpen(false)}
                    onReturnFocus={() => button.current?.focus()}
                />
            )}
        </>
    );
}
