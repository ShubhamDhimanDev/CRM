import { Head, Link } from '@inertiajs/react';
import {
    create,
    edit,
    index,
} from '@/actions/App/Modules/Leads/Http/Controllers/Admin/EmailSequenceController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { SequenceSwitch } from '@/components/leads/admin/sequence-switch';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { EmailSequenceSummary } from '@/types';

type Props = { sequences: EmailSequenceSummary[] };

/** The emails customers get while their deal stays in a stage (DES-0025, #54). */
export default function EmailSequencesAdmin({ sequences }: Props) {
    useAdminBreadcrumbs('Email sequences', index());

    const addButton = (
        <Button asChild>
            <Link href={create()}>Add sequence</Link>
        </Button>
    );

    return (
        <>
            <Head title="Email sequences" />
            <div className="page-header">
                <Heading
                    variant="small"
                    title="Email sequences"
                    description="Emails a customer gets one after the other while their deal stays in a stage. They stop when the deal moves on."
                />
                {sequences.length > 0 && addButton}
            </div>
            {sequences.length === 0 ? (
                <EmptyState
                    title="There are no sequences"
                    description="Add one, for example to follow up quotes that were not answered."
                >
                    {addButton}
                </EmptyState>
            ) : (
                <ul className="space-y-2">
                    {sequences.map((sequence) => (
                        <li
                            key={sequence.id}
                            className="flex items-center gap-4 panel p-3"
                        >
                            <div className="min-w-0 flex-1 space-y-1">
                                <p className="flex flex-wrap items-center gap-2">
                                    <Link
                                        href={edit(sequence.id)}
                                        className="font-medium break-words underline-offset-4 hover:underline"
                                    >
                                        {sequence.name}
                                    </Link>
                                    <Badge variant="outline">
                                        {sequence.stage}
                                    </Badge>
                                    {sequence.isStageGone && (
                                        <Badge variant="secondary">
                                            Stage archived
                                        </Badge>
                                    )}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {sequence.emails === 1
                                        ? '1 email'
                                        : `${sequence.emails} emails`}
                                    {sequence.stopsOnReply &&
                                        ' · stops when the customer replies'}
                                    {sequence.sent > 0 &&
                                        ` · ${sequence.sent} sent, ${sequence.opened} opened`}
                                </p>
                            </div>
                            <SequenceSwitch sequence={sequence} />
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
