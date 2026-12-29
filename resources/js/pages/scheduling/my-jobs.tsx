import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Check, ClipboardCheck, MapPin, Truck } from 'lucide-react';
import { useRef, useState } from 'react';
import { show } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { myJobs } from '@/actions/App/Modules/Scheduling/Http/Controllers/CalendarController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { CompleteJobDialog } from '@/components/scheduling/complete-job-dialog';
import { JobContactButtons } from '@/components/scheduling/job-contact-buttons';
import { LeaveForJobDialog } from '@/components/scheduling/leave-for-job-dialog';
import { OnTheWayNote } from '@/components/scheduling/on-the-way-note';
import { RouteLink } from '@/components/scheduling/route-link';
import { Button } from '@/components/ui/button';
import type { JobRow, MyJobsPageProps } from '@/types';

/** The jobs of the signed-in technician (DES-0010, TASK-0132). */
export default function MyJobs({
    today,
    jobs,
    route,
    done,
    late,
}: MyJobsPageProps) {
    const [completing, setCompleting] = useState<JobRow | null>(null);
    const [leaving, setLeaving] = useState<JobRow | null>(null);
    const heading = useRef<HTMLDivElement>(null);
    const dates = [...new Set(jobs.map(({ date }) => date))];

    setLayoutProps({ breadcrumbs: [{ title: 'My jobs', href: myJobs() }] });

    return (
        <>
            <Head title="My jobs" />
            <div className="w-full max-w-[110rem] space-y-8 px-4 py-5 md:px-6">
                <div
                    ref={heading}
                    tabIndex={-1}
                    className="space-y-3 outline-none"
                >
                    <Heading
                        title="My jobs"
                        description="Today and the next 7 days."
                    />
                    {route && (
                        <RouteLink
                            route={route}
                            label="Open the route through the jobs of today in Google Maps"
                        />
                    )}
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
                    <EmptyState title="No more jobs today and in the next 7 days" />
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
                            onLeave={setLeaving}
                        />
                    );
                })}

                {done.length > 0 && (
                    <JobSection
                        id="jobs-done"
                        title="Done today"
                        jobs={done}
                        onComplete={setCompleting}
                    />
                )}
            </div>

            {completing && (
                <CompleteJobDialog
                    booking={completing}
                    onClose={() => setCompleting(null)}
                    onReturnFocus={() => heading.current?.focus()}
                />
            )}
            {leaving && (
                <LeaveForJobDialog
                    booking={leaving}
                    onClose={() => setLeaving(null)}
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
    onLeave,
}: {
    id: string;
    title: string;
    jobs: JobRow[];
    withDay?: boolean;
    onComplete: (job: JobRow) => void;
    /** Left out where nobody sets off any more. */
    onLeave?: (job: JobRow) => void;
}) {
    return (
        <section aria-labelledby={id} className="space-y-3">
            <h2 id={id} className="text-xl font-medium">
                {title}
            </h2>
            <ol className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                {jobs.map((job) => (
                    <li
                        key={job.id}
                        className="flex flex-col gap-2 panel p-5 text-sm"
                    >
                        <p className="font-medium">
                            {withDay && `${job.day}, `}
                            {job.window}
                        </p>
                        {job.onTheWay && (
                            <OnTheWayNote onTheWay={job.onTheWay} />
                        )}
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
                        {job.notes && (
                            <p className="break-words whitespace-pre-line text-muted-foreground">
                                {job.notes}
                            </p>
                        )}
                        <div className="mt-auto flex flex-wrap gap-2 pt-2">
                            {job.status === 'scheduled' && (
                                <JobContactButtons
                                    title={job.title}
                                    directionsUrl={job.directionsUrl}
                                    phone={job.phone}
                                />
                            )}
                            <Button
                                variant="outline"
                                className="flex-1"
                                asChild
                            >
                                <Link
                                    href={show(job.id)}
                                    aria-label={`Open job: ${job.title}`}
                                >
                                    <ClipboardCheck aria-hidden="true" />
                                    Open job
                                </Link>
                            </Button>
                            {onLeave && job.canComplete && !job.onTheWay && (
                                <Button
                                    className="flex-1"
                                    aria-label={`On my way: ${job.title}, ${job.window}`}
                                    onClick={() => onLeave(job)}
                                >
                                    <Truck aria-hidden="true" />
                                    On my way
                                </Button>
                            )}
                            {job.canComplete && (
                                <Button
                                    variant={
                                        onLeave && !job.onTheWay
                                            ? 'outline'
                                            : 'default'
                                    }
                                    className="flex-1"
                                    aria-label={`Job done: ${job.title}, ${job.window}`}
                                    onClick={() => onComplete(job)}
                                >
                                    <Check aria-hidden="true" />
                                    Job done
                                </Button>
                            )}
                        </div>
                    </li>
                ))}
            </ol>
        </section>
    );
}
