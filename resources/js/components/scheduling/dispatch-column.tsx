import { Link } from '@inertiajs/react';
import { MapPin, TriangleAlert, Truck, UserRoundCog } from 'lucide-react';
import { show } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import { OnTheWayNote } from '@/components/scheduling/on-the-way-note';
import { RouteLink } from '@/components/scheduling/route-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { DispatchJob, DispatchTechnician } from '@/types';

/** The day of one technician: jobs in order, vehicle, route and absences. */
export function DispatchColumn({
    technician,
    onSend,
}: {
    technician: DispatchTechnician;
    onSend: (job: DispatchJob) => void;
}) {
    const { jobs, unavailable, route } = technician;
    const id = `dispatch-${technician.id}`;

    return (
        <section aria-labelledby={id} className="space-y-3 panel p-4">
            <div className="flex items-start gap-2">
                <span
                    aria-hidden="true"
                    className="mt-1 size-4 shrink-0 rounded-full border"
                    style={{
                        backgroundColor: technician.colour ?? 'transparent',
                    }}
                />
                <div className="min-w-0 flex-1">
                    <h2 id={id} className="font-medium break-words">
                        {technician.name}
                    </h2>
                    <p className="text-sm break-words text-muted-foreground">
                        {technician.vehicle ?? 'No usual vehicle'}
                    </p>
                </div>
                {!technician.canGetJobs && (
                    <Badge variant="outline">No new jobs</Badge>
                )}
            </div>

            {route && (
                <RouteLink
                    route={route}
                    label={`Open the route of ${technician.name} in Google Maps`}
                />
            )}

            {unavailable.length > 0 && (
                <ul className="space-y-1.5">
                    {unavailable.map((text) => (
                        <li
                            key={text}
                            className="rounded-xl bg-muted px-3 py-2 text-xs text-muted-foreground"
                        >
                            {text}
                        </li>
                    ))}
                </ul>
            )}

            {jobs.length === 0 ? (
                <p className="text-sm text-muted-foreground">No jobs</p>
            ) : (
                <ol className="space-y-2">
                    {jobs.map((job) => (
                        <li
                            key={job.id}
                            className="space-y-1.5 rounded-xl bg-well p-3 text-sm"
                        >
                            <p className="flex flex-wrap items-center justify-between gap-2 font-medium">
                                {job.window}
                                {job.status === 'completed' && (
                                    <Badge variant="outline">Done</Badge>
                                )}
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
                                <span className="block break-words text-muted-foreground">
                                    {job.customer}
                                </span>
                            </p>
                            <p className="flex gap-2">
                                <MapPin
                                    aria-hidden="true"
                                    className="mt-0.5 size-4 shrink-0"
                                />
                                <span className="sr-only">Address: </span>
                                {job.address ?? 'No address'}
                            </p>
                            {job.vehicle && (
                                <p className="flex gap-2">
                                    <Truck
                                        aria-hidden="true"
                                        className="mt-0.5 size-4 shrink-0"
                                    />
                                    <span className="sr-only">Vehicle: </span>
                                    {job.vehicle}
                                </p>
                            )}
                            {job.vehicleAlsoWith && (
                                <p className="flex gap-2 font-medium">
                                    <TriangleAlert
                                        aria-hidden="true"
                                        className="mt-0.5 size-4 shrink-0"
                                    />
                                    {job.vehicleAlsoWith} has this vehicle at
                                    the same time.
                                </p>
                            )}
                            {job.canChange && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label={`Change who does ${job.title}, ${job.window}`}
                                    onClick={() => onSend(job)}
                                >
                                    <UserRoundCog aria-hidden="true" />
                                    Change
                                </Button>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
