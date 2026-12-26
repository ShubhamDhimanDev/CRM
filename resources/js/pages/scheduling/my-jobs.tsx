import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Check, MapPin, Phone } from 'lucide-react';
import { useRef, useState } from 'react';
import { show } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { myJobs } from '@/actions/App/Modules/Scheduling/Http/Controllers/CalendarController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { CompleteJobDialog } from '@/components/scheduling/complete-job-dialog';
import { Button } from '@/components/ui/button';
import type { JobRow, MyJobsPageProps } from '@/types';

/** The jobs of the signed-in technician (DES-0010, TASK-0132). */
export default function MyJobs({ today, jobs, late }: MyJobsPageProps) {
    const [completing, setCompleting] = useState<JobRow | null>(null);
    const heading = useRef<HTMLDivElement>(null);
    const dates = [...new Set(jobs.map(({ date }) => date))];

    setLayoutProps({ breadcrumbs: [{ title: 'My jobs', href: myJobs() }] });

    return (
        <>
            <Head title="My jobs" />
            <div className="mx-auto w-full max-w-3xl space-y-8 px-4 py-6">
                <div ref={heading} tabIndex={-1} className="outline-none">
                    <Heading
                        variant="small"
                        title="My jobs"
                        description="Today and the next 7 days."
                    />
                </div>

                {late.length > 0 && (
                    <JobSection
                        id="jobs-late"
                        title="Not marked done yet"
                        jobs={late}
                        withDay
                        onComplete={setCompleting}
                    />
                )}

                {jobs.length === 0 && (
                    <EmptyState title="No jobs in the next days" />
                )}

                {dates.map((date) => {
                    const ofDay = jobs.filter((job) => job.date === date);

                    return (
                        <JobSection
                            key={date}
                            id={`jobs-${date}`}
                            title={
                                date === today
                                    ? `Today, ${ofDay[0].day}`
                                    : ofDay[0].day
                            }
                            jobs={ofDay}
                            onComplete={setCompleting}
                        />
                    );
                })}
            </div>

            {completing && (
                <CompleteJobDialog
                    booking={completing}
                    onClose={() => setCompleting(null)}
                    onReturnFocus={() => heading.current?.focus()}
                />
            )}
        </>
    );
}

function JobSection({
    id,
    title,
    jobs,
    withDay = false,
    onComplete,
}: {
    id: string;
    title: string;
    jobs: JobRow[];
    withDay?: boolean;
    onComplete: (job: JobRow) => void;
}) {
    return (
        <section aria-labelledby={id} className="space-y-3">
            <h2 id={id} className="text-base font-medium">
                {title}
            </h2>
            <ol className="space-y-3">
                {jobs.map((job) => (
                    <li
                        key={job.id}
                        className="space-y-2 rounded-lg border p-4 text-sm"
                    >
                        <p className="font-medium">
                            {withDay && `${job.day}, `}
                            {job.window}
                        </p>
                        <p>
                            <Link
                                href={show(job.id)}
                                className="font-medium break-words underline-offset-4 hover:underline"
                            >
                                {job.title}
                            </Link>
                            <span className="block text-muted-foreground">
                                {job.customer}
                            </span>
                        </p>
                        {job.address && (
                            <p className="flex gap-2">
                                <MapPin
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                <span className="sr-only">Address: </span>
                                {job.address}
                            </p>
                        )}
                        {job.phone && (
                            <p className="flex gap-2">
                                <Phone
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                <a
                                    href={`tel:${job.phone.replaceAll(/[^\d+]/g, '')}`}
                                    className="underline-offset-4 hover:underline"
                                >
                                    <span className="sr-only">Call </span>
                                    {job.phone}
                                </a>
                            </p>
                        )}
                        {job.notes && (
                            <p className="break-words whitespace-pre-line text-muted-foreground">
                                {job.notes}
                            </p>
                        )}
                        {job.canComplete && (
                            <Button
                                size="sm"
                                variant="outline"
                                aria-label={`Job done: ${job.title}, ${job.window}`}
                                onClick={() => onComplete(job)}
                            >
                                <Check aria-hidden="true" />
                                Job done
                            </Button>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}
