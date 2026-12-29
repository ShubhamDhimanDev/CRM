import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { show as showContact } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { show as showBooking } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import {
    dismiss,
    update,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/ServiceReminderController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RowActions } from '@/components/admin/row-actions';
import { ListCell } from '@/components/data-table/list-cell';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { controlProps, errorWithin } from '@/lib/form-errors';
import type { ServiceReminder } from '@/types';

/** The next services of what customers own (DES-0028). */
export function ServiceReminderList({
    reminders,
    showsContact,
}: {
    reminders: ServiceReminder[];
    /** False on the page of the contact itself. */
    showsContact: boolean;
}) {
    return (
        <ul className="divide-y panel" aria-label="Service reminders">
            {reminders.map((reminder) => (
                <Row
                    key={reminder.id}
                    reminder={reminder}
                    showsContact={showsContact}
                />
            ))}
        </ul>
    );
}

function Row({
    reminder,
    showsContact,
}: {
    reminder: ServiceReminder;
    showsContact: boolean;
}) {
    const [dialog, setDialog] = useState<'move' | 'dismiss' | null>(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const { contact, booking } = reminder;
    const vehicle = reminder.vehicle ?? 'Not known what it was for';
    const close = {
        onClose: () => setDialog(null),
        onReturnFocus: () => menuButton.current?.focus(),
    };

    return (
        <li className="flex items-start justify-between gap-2 px-4 py-3 text-sm">
            <div className="min-w-0 space-y-1">
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span
                        className={
                            reminder.vehicle === null
                                ? 'text-muted-foreground'
                                : 'font-medium break-words'
                        }
                    >
                        {vehicle}
                    </span>
                    {reminder.isOverdue && (
                        <Badge variant="destructive">Overdue</Badge>
                    )}
                    {booking && <Badge variant="secondary">Job booked</Badge>}
                    {reminder.status === 'done' && (
                        <Badge variant="secondary">Done</Badge>
                    )}
                    {reminder.status === 'dismissed' && (
                        <Badge variant="outline">Not needed</Badge>
                    )}
                </p>
                {showsContact && (
                    <p>
                        <Link
                            href={showContact(contact.id)}
                            className="break-words underline-offset-4 hover:underline"
                        >
                            {contact.name}
                        </Link>
                    </p>
                )}
                <p>
                    Due <ListCell type="date" value={reminder.dueOn} />
                    {reminder.servicedOn && (
                        <span className="text-muted-foreground">
                            , last service{' '}
                            <ListCell type="date" value={reminder.servicedOn} />
                        </span>
                    )}
                </p>
                {booking && (
                    <p>
                        {booking.canView ? (
                            <Link
                                href={showBooking(booking.id)}
                                className="underline underline-offset-4"
                            >
                                {booking.time}
                            </Link>
                        ) : (
                            booking.time
                        )}
                    </p>
                )}
                {(reminder.remindedAt || reminder.callPlannedAt) && (
                    <p className="text-muted-foreground">
                        {[
                            reminder.remindedAt &&
                                `Emailed on ${dayOf(reminder.remindedAt)}`,
                            reminder.callPlannedAt &&
                                `Task to call made on ${dayOf(reminder.callPlannedAt)}`,
                        ]
                            .filter(Boolean)
                            .join('. ')}
                    </p>
                )}
            </div>
            {reminder.canUpdate && (
                <RowActions
                    label={`Actions for ${vehicle}, ${contact.name}`}
                    triggerRef={menuButton}
                    actions={[
                        {
                            label: 'Change the date',
                            onSelect: () => setDialog('move'),
                        },
                        {
                            label: 'No longer needed',
                            onSelect: () => setDialog('dismiss'),
                        },
                    ]}
                />
            )}
            {dialog === 'move' && <MoveDialog reminder={reminder} {...close} />}
            {dialog === 'dismiss' && (
                <DismissDialog reminder={reminder} {...close} />
            )}
        </li>
    );
}

function dayOf(moment: string): string {
    return new Date(moment).toLocaleDateString(undefined, {
        dateStyle: 'medium',
    });
}

type DialogProps = {
    reminder: ServiceReminder;
    onClose: () => void;
    onReturnFocus: () => void;
};

function MoveDialog({ reminder, onClose, onReturnFocus }: DialogProps) {
    const form = useForm({ due_on: reminder.dueOn });

    return (
        <FormDialog
            title="Change the date of the next service"
            description={
                reminder.remindedAt
                    ? 'The customer had an email already and gets another before the new date.'
                    : 'The customer gets an email before that date.'
            }
            submitLabel="Save"
            isProcessing={form.processing}
            error={errorWithin(form.errors, 'reminder')}
            onSubmit={() =>
                form.submit(update(reminder.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="service-due-on"
                label="Due on"
                error={form.errors.due_on}
            >
                <Input
                    {...controlProps('service-due-on', form.errors.due_on)}
                    type="date"
                    value={form.data.due_on}
                    onChange={(event) =>
                        form.setData('due_on', event.target.value)
                    }
                    className="max-w-44"
                    required
                />
            </FormField>
        </FormDialog>
    );
}

function DismissDialog({ reminder, onClose, onReturnFocus }: DialogProps) {
    const form = useForm({});

    return (
        <FormDialog
            title="Close this reminder?"
            description={`${reminder.contact.name} is not reminded of this service. After the next job a new one is planned.`}
            submitLabel="Close reminder"
            isProcessing={form.processing}
            error={Object.values<string | undefined>(form.errors)[0]}
            onSubmit={() =>
                form.submit(dismiss(reminder.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        />
    );
}
