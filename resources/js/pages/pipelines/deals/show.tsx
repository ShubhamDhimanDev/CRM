import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import {
    CircleX,
    Mail,
    Pencil,
    Phone,
    RotateCcw,
    Trash2,
    Trophy,
    UserRound,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { show as showContact } from '@/actions/App/Modules/Contacts/Http/Controllers/ContactController';
import {
    destroy,
    index,
    show,
} from '@/actions/App/Modules/Pipelines/Http/Controllers/DealController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RecordEmails } from '@/components/communications/record-emails';
import { CustomFieldValues } from '@/components/custom-fields/custom-field-values';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import { priorityLabels } from '@/components/pipelines/deals/deal-fields';
import { DealOwnerDialog } from '@/components/pipelines/deals/deal-owner-dialog';
import { EditDealDialog } from '@/components/pipelines/deals/edit-deal-dialog';
import { LostDealDialog } from '@/components/pipelines/deals/lost-deal-dialog';
import { ReopenDealDialog } from '@/components/pipelines/deals/reopen-deal-dialog';
import { WonDealDialog } from '@/components/pipelines/deals/won-deal-dialog';
import {
    Detail,
    RecordColumn,
    RecordColumns,
    Section,
} from '@/components/record-details';
import { RecordPanels } from '@/components/record-panels/record-panels';
import { RecordTasks } from '@/components/tasks/record-tasks';
import { RecordTimeline } from '@/components/timeline/record-timeline';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { fieldError } from '@/lib/form-errors';
import { timeSince } from '@/lib/time-since';
import type { DealDetails, DealShowPageProps } from '@/types';

const statusLabels: Record<DealDetails['status'], string> = {
    open: 'Open',
    won: 'Won',
    lost: 'Lost',
};

export default function DealShow({
    deal,
    stageHistory,
    panels,
    assignment,
    openStages,
    customFieldLayout,
    labels,
    can,
}: DealShowPageProps) {
    const [dialog, setDialog] = useState<
        'won' | 'lost' | 'reopen' | 'edit' | 'owner' | 'delete' | null
    >(null);
    const actions = useRef<HTMLDivElement>(null);
    const wonButton = useRef<HTMLButtonElement>(null);
    const lostButton = useRef<HTMLButtonElement>(null);
    const reopenButton = useRef<HTMLButtonElement>(null);
    const editButton = useRef<HTMLButtonElement>(null);
    const ownerButton = useRef<HTMLButtonElement>(null);
    const deleteButton = useRef<HTMLButtonElement>(null);
    const deleteForm = useForm({});
    const singular = labels.singular.toLowerCase();
    const { contact } = deal;

    // Closing and reopening take away the button that opened the dialog.
    const focusButton = (button: HTMLButtonElement | null) =>
        (button ?? actions.current)?.focus();

    setLayoutProps({
        breadcrumbs: [
            { title: labels.plural, href: index() },
            { title: deal.title, href: show(deal.id) },
        ],
    });

    return (
        <>
            <Head title={deal.title} />
            <div className="w-full max-w-[110rem] space-y-6 px-4 py-5 md:px-6">
                <div className="page-header">
                    <div className="min-w-0 space-y-2">
                        <Heading
                            title={deal.title}
                            description={`${deal.pipeline.name}, for ${contact.displayName}`}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant={
                                    deal.status === 'lost'
                                        ? 'destructive'
                                        : 'default'
                                }
                            >
                                {statusLabels[deal.status]}
                            </Badge>
                            {deal.priority !== 'normal' && (
                                <Badge variant="outline">
                                    {priorityLabels[deal.priority]} priority
                                </Badge>
                            )}
                        </div>
                    </div>
                    <div
                        ref={actions}
                        role="group"
                        aria-label="Actions"
                        tabIndex={-1}
                        className="flex flex-wrap gap-2 outline-none"
                    >
                        {can.close && (
                            <>
                                <Button
                                    ref={wonButton}
                                    size="sm"
                                    onClick={() => setDialog('won')}
                                >
                                    <Trophy aria-hidden="true" />
                                    Won
                                </Button>
                                <Button
                                    ref={lostButton}
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setDialog('lost')}
                                >
                                    <CircleX aria-hidden="true" />
                                    Lost
                                </Button>
                            </>
                        )}
                        {can.reopen && (
                            <Button
                                ref={reopenButton}
                                size="sm"
                                onClick={() => setDialog('reopen')}
                            >
                                <RotateCcw aria-hidden="true" />
                                Reopen
                            </Button>
                        )}
                        {can.update && (
                            <Button
                                ref={editButton}
                                variant="outline"
                                size="sm"
                                onClick={() => setDialog('edit')}
                            >
                                <Pencil aria-hidden="true" />
                                Edit
                            </Button>
                        )}
                        {can.assign && (
                            <Button
                                ref={ownerButton}
                                variant="outline"
                                size="sm"
                                onClick={() => setDialog('owner')}
                            >
                                <UserRound aria-hidden="true" />
                                Change owner
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                ref={deleteButton}
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    deleteForm.clearErrors();
                                    setDialog('delete');
                                }}
                            >
                                <Trash2 aria-hidden="true" />
                                Delete
                            </Button>
                        )}
                    </div>
                </div>

                <RecordColumns>
                    <RecordColumn>
                        <Section id="deal-details" title="Details">
                            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                                <Detail label="Stage">
                                    {deal.stage.name}
                                    <span className="text-muted-foreground">
                                        {' '}
                                        for {timeSince(deal.stageEnteredAt)}
                                    </span>
                                </Detail>
                                <Detail label="Value">
                                    <ListCell type="money" value={deal.value} />
                                </Detail>
                                <Detail label="Priority">
                                    {priorityLabels[deal.priority]}
                                </Detail>
                                <Detail label="Owner">
                                    <ListCell
                                        type="text"
                                        value={deal.owner?.name}
                                    />
                                </Detail>
                                <Detail label="Team">
                                    <ListCell
                                        type="text"
                                        value={deal.team?.name}
                                    />
                                </Detail>
                                <Detail label="Added">
                                    <ListCell
                                        type="date"
                                        value={deal.createdAt}
                                    />
                                </Detail>
                                <Detail label="First contacted">
                                    <ListCell
                                        type="date"
                                        value={deal.firstContactedAt}
                                    />
                                </Detail>
                                <Detail label="Last activity">
                                    <ListCell
                                        type="date"
                                        value={deal.lastActivityAt}
                                    />
                                </Detail>
                                {deal.status === 'won' && (
                                    <Detail label="Won">
                                        <ListCell
                                            type="date"
                                            value={deal.wonAt}
                                        />
                                    </Detail>
                                )}
                                {deal.status === 'lost' && (
                                    <>
                                        <Detail label="Lost">
                                            <ListCell
                                                type="date"
                                                value={deal.lostAt}
                                            />
                                        </Detail>
                                        <Detail label="Lost reason">
                                            <ListCell
                                                type="text"
                                                value={deal.lostReason}
                                            />
                                            {deal.lostNote && (
                                                <p className="whitespace-pre-line text-muted-foreground">
                                                    {deal.lostNote}
                                                </p>
                                            )}
                                        </Detail>
                                    </>
                                )}
                                <Detail label="Tags">
                                    <ListCell
                                        type="multi"
                                        value={deal.tags.map(
                                            ({ name, colour }) => ({
                                                label: name,
                                                colour,
                                            }),
                                        )}
                                    />
                                </Detail>
                            </dl>
                        </Section>

                        <Section id="deal-contact-details" title="Contact">
                            <dl className="grid gap-x-6 gap-y-3 @md:grid-cols-2">
                                <Detail label="Name">
                                    {contact.canView ? (
                                        <Link
                                            href={showContact(contact.id)}
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            {contact.displayName}
                                        </Link>
                                    ) : (
                                        contact.displayName
                                    )}
                                </Detail>
                                <Detail label="Email">
                                    {contact.email ? (
                                        <a
                                            href={`mailto:${contact.email}`}
                                            className="inline-flex max-w-full items-center gap-1 break-all underline-offset-4 hover:underline"
                                        >
                                            <Mail
                                                aria-hidden="true"
                                                className="size-4 shrink-0"
                                            />
                                            {contact.email}
                                        </a>
                                    ) : (
                                        <ListCell type="text" value={null} />
                                    )}
                                </Detail>
                                <Detail label="Phone">
                                    {contact.phone ? (
                                        <a
                                            href={`tel:${contact.phone.replaceAll(/[^\d+]/g, '')}`}
                                            className="inline-flex items-center gap-1 underline-offset-4 hover:underline"
                                        >
                                            <Phone
                                                aria-hidden="true"
                                                className="size-4 shrink-0"
                                            />
                                            {contact.phone}
                                        </a>
                                    ) : (
                                        <ListCell type="text" value={null} />
                                    )}
                                </Detail>
                            </dl>
                        </Section>

                        {customFieldLayout.length > 0 && (
                            <CustomFieldValues
                                fields={customFieldLayout}
                                values={deal.customFields}
                            />
                        )}

                        <RecordPanels panels={panels} />
                    </RecordColumn>
                    <RecordColumn>
                        <RecordTasks
                            // Closing the deal cancels its tasks.
                            key={`${deal.id}-${deal.status}`}
                            record={{
                                type: 'pipelines.deal',
                                id: deal.id,
                                title: deal.title,
                                detail: null,
                            }}
                        />

                        <RecordEmails
                            key={`emails-${deal.id}`}
                            record={{ type: 'pipelines.deal', id: deal.id }}
                        />

                        <Section id="deal-stage-history" title="Stage history">
                            <ol className="space-y-2 text-sm">
                                {stageHistory.map((change) => (
                                    <li key={change.id}>
                                        <span className="font-medium">
                                            {change.from === null
                                                ? `Started in ${change.to}`
                                                : `${change.from} to ${change.to}`}
                                        </span>{' '}
                                        <span className="text-muted-foreground">
                                            {change.by && `by ${change.by}, `}
                                            <ListCell
                                                type="date"
                                                value={change.at}
                                            />
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </Section>

                        <RecordTimeline
                            key={`timeline-${deal.id}`}
                            record={{ type: 'pipelines.deal', id: deal.id }}
                        />
                    </RecordColumn>
                </RecordColumns>
            </div>

            {dialog === 'won' && (
                <WonDealDialog
                    deal={deal}
                    customFieldLayout={customFieldLayout}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => focusButton(wonButton.current)}
                />
            )}

            {dialog === 'lost' && (
                <LostDealDialog
                    deal={deal}
                    customFieldLayout={customFieldLayout}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => focusButton(lostButton.current)}
                />
            )}

            {dialog === 'reopen' && (
                <ReopenDealDialog
                    deal={deal}
                    stages={openStages}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => focusButton(reopenButton.current)}
                />
            )}

            {dialog === 'edit' && (
                <EditDealDialog
                    deal={deal}
                    customFieldLayout={customFieldLayout}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}

            {dialog === 'owner' && (
                <DealOwnerDialog
                    deal={deal}
                    assignment={assignment}
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => ownerButton.current?.focus()}
                />
            )}

            {dialog === 'delete' && (
                <FormDialog
                    title={`Delete ${deal.title}?`}
                    description={`The ${singular} disappears from the board, lists and searches. The contact stays.`}
                    submitLabel={`Delete ${singular}`}
                    isDestructive
                    isProcessing={deleteForm.processing}
                    error={fieldError(deleteForm.errors, 'deal')}
                    onSubmit={() =>
                        deleteForm.submit(destroy(deal.id), {
                            preserveScroll: true,
                        })
                    }
                    onClose={() => setDialog(null)}
                    onReturnFocus={() => deleteButton.current?.focus()}
                />
            )}
        </>
    );
}
