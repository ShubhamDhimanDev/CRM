import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { CalendarClock, Check, CircleX, Pencil, Truck } from 'lucide-react';
import { useRef, useState } from 'react';
import { show as showContact } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import { show as showDeal } from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import {
    cancel,
    editTime,
    show,
    update,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { index as calendar } from '@/actions/App/Modules/Scheduling/Http/Controllers/CalendarController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { CustomFieldValues } from '@/components/custom-fields/custom-field-values';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import { Detail, Section } from '@/components/record-details';
import { BookingDetailFields } from '@/components/scheduling/booking-detail-fields';
import { BookingStatusBadge } from '@/components/scheduling/booking-status-badge';
import { CompleteJobDialog } from '@/components/scheduling/complete-job-dialog';
import { JobChecklist } from '@/components/scheduling/job-checklist';
import { JobContactButtons } from '@/components/scheduling/job-contact-buttons';
import { JobPhotos } from '@/components/scheduling/job-photos';
import { JobSignature } from '@/components/scheduling/job-signature';
import { LeaveForJobDialog } from '@/components/scheduling/leave-for-job-dialog';
import { OnTheWayNote } from '@/components/scheduling/on-the-way-note';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { controlProps, fieldError } from '@/lib/form-errors';
import type { BookingPageData, BookingPageProps } from '@/types';

const linkClasses = 'font-medium underline-offset-4 hover:underline';

/** A booked job: when, where, for whom, and what to know (DES-0010 B5). */
export default function BookingShow({
    booking,
    customFieldLayout,
    can,
}: BookingPageProps) {
    const [dialog, setDialog] = useState<
        'leave' | 'complete' | 'details' | 'cancel' | null
    >(null);
    const actions = useRef<HTMLDivElement>(null);
    const close = () => setDialog(null);
    // Completing and cancelling take away the buttons that opened the dialog.
    const focusActions = () => actions.current?.focus();
    const { contact, deal, sheet } = booking;
    const canLeave = booking.canComplete && !booking.onTheWay;

    setLayoutProps({
        breadcrumbs: [
            { title: 'Calendar', href: calendar() },
            { title: booking.title, href: show(booking.id) },
        ],
    });

    return (
        <>
            <Head title={`Job: ${booking.title}`} />
            <div className="w-full max-w-5xl space-y-8 px-4 py-5 md:px-6">
                <div className="page-header">
                    <div className="min-w-0 space-y-2">
                        <Heading
                            title={booking.title}
                            description={`${booking.day}, ${booking.window}`}
                        />
                        <BookingStatusBadge status={booking.status} />
                    </div>
                    <div
                        ref={actions}
                        role="group"
                        aria-label="Actions"
                        tabIndex={-1}
                        className="flex flex-wrap gap-2 outline-none"
                    >
                        {canLeave && (
                            <Button
                                size="sm"
                                onClick={() => setDialog('leave')}
                            >
                                <Truck aria-hidden="true" />
                                On my way
                            </Button>
                        )}
                        {booking.canComplete && (
                            <Button
                                variant={canLeave ? 'outline' : 'default'}
                                size="sm"
                                className="max-md:hidden"
                                onClick={() => setDialog('complete')}
                            >
                                <Check aria-hidden="true" />
                                Job done
                            </Button>
                        )}
                        {can.update && (
                            <>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={editTime(booking.id)}>
                                        <CalendarClock aria-hidden="true" />
                                        Move
                                    </Link>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setDialog('details')}
                                >
                                    <Pencil aria-hidden="true" />
                                    Address and notes
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setDialog('cancel')}
                                >
                                    <CircleX aria-hidden="true" />
                                    Cancel job
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {can.complete && !booking.canComplete && (
                    <p className="text-sm text-muted-foreground">
                        You can mark this job done from its day on.
                    </p>
                )}

                {booking.onTheWay && (
                    <div role="status" className="space-y-1">
                        <OnTheWayNote onTheWay={booking.onTheWay} />
                        <p className="text-sm text-muted-foreground">
                            {messageNote(booking)}
                        </p>
                    </div>
                )}

                {(booking.address || contact.phone) && (
                    <div className="space-y-3">
                        {booking.address && (
                            <p className="break-words">{booking.address}</p>
                        )}
                        <div className="flex max-w-sm gap-2">
                            <JobContactButtons
                                title={booking.title}
                                directionsUrl={booking.directionsUrl}
                                phone={contact.phone}
                            />
                        </div>
                    </div>
                )}

                {booking.notes && (
                    <Section id="job-notes" title="Notes for the technician">
                        <p className="text-sm break-words whitespace-pre-line">
                            {booking.notes}
                        </p>
                    </Section>
                )}

                {customFieldLayout.length > 0 && (
                    <CustomFieldValues
                        fields={customFieldLayout}
                        values={booking.customFields}
                    />
                )}

                {sheet.checklist.length > 0 && (
                    <JobChecklist
                        bookingId={booking.id}
                        items={sheet.checklist}
                        canChange={can.complete}
                    />
                )}

                {(can.complete || sheet.photos.length > 0) && (
                    <JobPhotos
                        bookingId={booking.id}
                        photos={sheet.photos}
                        max={sheet.photosMax}
                        canChange={can.complete}
                    />
                )}

                {(can.complete || sheet.signature) && (
                    <JobSignature
                        bookingId={booking.id}
                        customer={contact.displayName}
                        signature={sheet.signature}
                        statement={sheet.statement}
                        canSign={booking.canComplete}
                    />
                )}

                {booking.canComplete && (
                    <Button
                        size="lg"
                        className="w-full md:hidden"
                        onClick={() => setDialog('complete')}
                    >
                        <Check aria-hidden="true" />
                        Job done
                    </Button>
                )}

                <Section id="job-details" title="Details">
                    <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                        <Detail label="Customer">
                            {contact.canView ? (
                                <Link
                                    href={showContact(contact.id)}
                                    className={linkClasses}
                                >
                                    {contact.displayName}
                                </Link>
                            ) : (
                                contact.displayName
                            )}
                        </Detail>
                        <Detail label="Phone">
                            {contact.phone ? (
                                <a
                                    href={`tel:${contact.phone.replaceAll(/[^\d+]/g, '')}`}
                                    className={linkClasses}
                                >
                                    {contact.phone}
                                </a>
                            ) : (
                                <ListCell type="text" value={null} />
                            )}
                        </Detail>
                        <Detail label="Address">
                            <ListCell type="text" value={booking.address} />
                        </Detail>
                        <Detail label="Technician">
                            {booking.technician.name}
                        </Detail>
                        {booking.vehicle && (
                            <Detail label="Vehicle">{booking.vehicle}</Detail>
                        )}
                        <Detail label="Deal">
                            {deal.canView ? (
                                <Link
                                    href={showDeal(deal.id)}
                                    className={linkClasses}
                                >
                                    {deal.title}
                                </Link>
                            ) : (
                                deal.title
                            )}
                        </Detail>
                        <Detail label="Owner">
                            <ListCell type="text" value={booking.owner} />
                        </Detail>
                        <Detail label="Booked">
                            <ListCell type="date" value={booking.createdAt} />
                            {booking.createdBy && ` by ${booking.createdBy}`}
                            {booking.moves > 0 &&
                                `, moved ${booking.moves === 1 ? 'once' : `${booking.moves} times`}`}
                        </Detail>
                        {booking.completedAt && (
                            <Detail label="Done">
                                <ListCell
                                    type="date"
                                    value={booking.completedAt}
                                />
                                {booking.completedBy &&
                                    ` by ${booking.completedBy}`}
                            </Detail>
                        )}
                        {booking.cancelledAt && (
                            <Detail label="Cancelled">
                                <ListCell
                                    type="date"
                                    value={booking.cancelledAt}
                                />
                                {booking.cancelledBy &&
                                    ` by ${booking.cancelledBy}`}
                                {booking.cancelReason &&
                                    `: ${booking.cancelReason}`}
                            </Detail>
                        )}
                    </dl>
                </Section>

                {booking.completionNote && (
                    <Section
                        id="job-result"
                        title="Note about the finished job"
                    >
                        <p className="text-sm break-words whitespace-pre-line">
                            {booking.completionNote}
                        </p>
                    </Section>
                )}
            </div>

            {dialog === 'leave' && (
                <LeaveForJobDialog
                    booking={booking}
                    onClose={close}
                    onReturnFocus={focusActions}
                />
            )}
            {dialog === 'complete' && (
                <CompleteJobDialog
                    booking={booking}
                    missing={sheet.missing}
                    onClose={close}
                    onReturnFocus={focusActions}
                />
            )}
            {dialog === 'details' && (
                <DetailsDialog
                    booking={booking}
                    onClose={close}
                    onReturnFocus={focusActions}
                />
            )}
            {dialog === 'cancel' && (
                <CancelDialog
                    booking={booking}
                    onClose={close}
                    onReturnFocus={focusActions}
                />
            )}
        </>
    );
}

/** Whether the customer knows that the technician is on the way. */
function messageNote({
    onTheWayMessage,
    isReachable,
}: BookingPageData): string | null {
    if (onTheWayMessage === 'sent') {
        return 'The customer was told.';
    }

    if (onTheWayMessage === 'queued') {
        return 'The message to the customer is being sent.';
    }

    if (onTheWayMessage !== null || !isReachable) {
        return 'No message reached the customer. Please call them.';
    }

    return null;
}

type DialogProps = {
    booking: BookingPageData;
    onClose: () => void;
    onReturnFocus: () => void;
};

function DetailsDialog({ booking, onClose, onReturnFocus }: DialogProps) {
    const form = useForm(booking.details);

    return (
        <FormDialog
            title="Address and notes"
            description="The address of this job only; the contact keeps its own."
            submitLabel="Save"
            isProcessing={form.processing}
            error={fieldError(form.errors, 'booking')}
            onSubmit={() =>
                form.submit(update(booking.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <BookingDetailFields
                values={form.data}
                onChange={(key, value) => form.setData(key, value)}
                errors={form.errors}
            />
        </FormDialog>
    );
}

function CancelDialog({ booking, onClose, onReturnFocus }: DialogProps) {
    const form = useForm({ reason: '' });

    return (
        <FormDialog
            title="Cancel this job?"
            description="You cannot undo this. The customer gets an email if that is switched on. The deal stays in its stage."
            submitLabel="Cancel job"
            closeLabel="Keep job"
            isDestructive
            isProcessing={form.processing}
            error={fieldError(form.errors, 'booking')}
            onSubmit={() =>
                form.submit(cancel(booking.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="reason"
                label="Reason (optional)"
                description="Shown on the timeline of the deal, not to the customer."
                error={form.errors.reason}
            >
                <Input
                    {...controlProps('reason', form.errors.reason)}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                    maxLength={255}
                />
            </FormField>
        </FormDialog>
    );
}
