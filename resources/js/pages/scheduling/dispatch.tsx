import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Scheduling/Http/Controllers/DispatchController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { DispatchColumn } from '@/components/scheduling/dispatch-column';
import { DispatchDialog } from '@/components/scheduling/dispatch-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DispatchJob, DispatchPageProps } from '@/types';

const visitOptions = {
    only: ['board'],
    preserveState: true,
    preserveScroll: true,
    replace: true,
};

/** Who does which job of a day, and with which vehicle (DES-0022). */
export default function DispatchPage({ board }: DispatchPageProps) {
    const [sending, setSending] = useState<{
        job: DispatchJob;
        technicianId: number;
    } | null>(null);
    const heading = useRef<HTMLDivElement>(null);
    const at = (date: string) => index({ query: { date } });

    setLayoutProps({ breadcrumbs: [{ title: 'Dispatch', href: index() }] });

    return (
        <>
            <Head title="Dispatch" />
            <div className="space-y-4 px-4 py-5 md:px-6">
                <div className="page-header justify-between">
                    <div
                        ref={heading}
                        tabIndex={-1}
                        aria-live="polite"
                        className="outline-none"
                    >
                        <Heading title="Dispatch" description={board.label} />
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={at(board.previous)}
                                {...visitOptions}
                                aria-label="Previous day"
                            >
                                <ChevronLeft aria-hidden="true" />
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={at(board.today)} {...visitOptions}>
                                Today
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link
                                href={at(board.next)}
                                {...visitOptions}
                                aria-label="Next day"
                            >
                                <ChevronRight aria-hidden="true" />
                            </Link>
                        </Button>
                        <Input
                            key={board.date}
                            type="date"
                            aria-label="Go to a day"
                            defaultValue={board.date}
                            className="h-9 w-40"
                            // While typing, the browser reports half a date too.
                            onBlur={(event) => {
                                const { value } = event.target;

                                if (value && value !== board.date) {
                                    router.visit(at(value), visitOptions);
                                }
                            }}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.currentTarget.blur();
                                }
                            }}
                        />
                    </div>
                </div>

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
