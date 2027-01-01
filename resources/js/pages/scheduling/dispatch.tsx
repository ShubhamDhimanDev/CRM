import { Head, setLayoutProps } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Scheduling/Http/Controllers/DispatchController';
import { EmptyState } from '@/components/empty-state';
import { DispatchColumn } from '@/components/scheduling/dispatch-column';
import { DispatchDialog } from '@/components/scheduling/dispatch-dialog';
import { DispatchHeader } from '@/components/scheduling/dispatch-header';
import type { DispatchJob, DispatchPageProps } from '@/types';

/** Who does which job of a day, and with which vehicle (DES-0022). */
export default function DispatchPage({
    board,
    hasMap,
    connectMapUrl,
}: DispatchPageProps) {
    const [sending, setSending] = useState<{
        job: DispatchJob;
        technicianId: number;
    } | null>(null);
    const heading = useRef<HTMLDivElement>(null);

    setLayoutProps({ breadcrumbs: [{ title: 'Dispatch', href: index() }] });

    return (
        <>
            <Head title="Dispatch" />
            <div className="space-y-4 px-4 py-5 md:px-6">
                <DispatchHeader
                    board={board}
                    view="list"
                    hasMap={hasMap}
                    connectMapUrl={connectMapUrl}
                    headingRef={heading}
                />

                {board.technicians.length === 0 ? (
                    <EmptyState
                        title="There is nobody to show"
                        description="Somebody who manages technicians has to add them first."
                    />
                ) : (
                    <div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {board.technicians.map((technician) => (
                            <DispatchColumn
                                key={technician.id}
                                technician={technician}
                                onSend={(job) =>
                                    setSending({
                                        job,
                                        technicianId: technician.id,
                                    })
                                }
                            />
                        ))}
                    </div>
                )}
            </div>

            {sending && (
                <DispatchDialog
                    {...sending}
                    board={board}
                    onClose={() => setSending(null)}
                    // The job may be in another column by now.
                    onReturnFocus={() => heading.current?.focus()}
                />
            )}
        </>
    );
}
