import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { UserRoundCog } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { show } from '@/actions/App/Modules/Scheduling/Http/Controllers/BookingController';
import {
    index,
    map as mapPage,
} from '@/actions/App/Modules/Scheduling/Http/Controllers/DispatchController';
import { EmptyState } from '@/components/empty-state';
import { DispatchDialog } from '@/components/scheduling/dispatch-dialog';
import { DispatchHeader } from '@/components/scheduling/dispatch-header';
import { JobMap } from '@/components/scheduling/job-map';
import type { MapJob, MapLine } from '@/components/scheduling/job-map';
import { MapTechnician } from '@/components/scheduling/map-technician';
import { OnTheWayNote } from '@/components/scheduling/on-the-way-note';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { LatLng } from '@/lib/google-maps';
import type {
    DispatchJob,
    DispatchMapPageProps,
    DispatchTechnician,
    MapPlace,
} from '@/types';

/** For technicians without a colour of their own. */
const NO_COLOUR = '#52525B';

const toPosition = (place: MapPlace): LatLng => ({
    lat: place.latitude,
    lng: place.longitude,
});

/** The dispatch board of a day on a map (DES-0041). */
export default function DispatchMapPage({
    board,
    setup,
    map,
}: DispatchMapPageProps) {
    const [hidden, setHidden] = useState<number[]>([]);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [sending, setSending] = useState<{
        job: DispatchJob;
        technicianId: number;
    } | null>(null);
    const heading = useRef<HTMLDivElement>(null);

    setLayoutProps({
        breadcrumbs: [
            { title: 'Dispatch', href: index() },
            { title: 'Map', href: mapPage() },
        ],
    });

    const isOfThisDay = map?.date === board.date;
    const isSearching =
        map === undefined || !isOfThisDay || (map.pending > 0 && !map.failed);

    // The server looks up a few addresses at a time.
    useEffect(() => {
        if (map !== undefined && isSearching) {
            router.reload({ only: ['map'] });
        }
    }, [map, isSearching]);

    const places = new Map(
        isOfThisDay ? map.places.map(({ jobId, place }) => [jobId, place]) : [],
    );
    const business =
        isOfThisDay && map.business ? toPosition(map.business) : null;
    const visible = board.technicians.filter(({ id }) => !hidden.includes(id));
    const jobs = visible.flatMap((technician) => jobsOnMap(technician, places));
    const lines = visible.map((technician): MapLine => ({
        id: technician.id,
        colour: technician.colour ?? NO_COLOUR,
        path: [
            ...(business ? [business] : []),
            ...jobsOnMap(technician, places).map(({ position }) => position),
        ],
    }));
    const selected = visible
        .flatMap((technician) =>
            technician.jobs.map((job) => ({ job, technician })),
        )
        .find(({ job }) => job.id === selectedId);

    return (
        <>
            <Head title="Dispatch map" />
            <div className="space-y-4 px-4 py-5 md:px-6">
                <DispatchHeader
                    board={board}
                    view="map"
                    hasMap
                    headingRef={heading}
                />

                <div className="grid items-start gap-4 lg:grid-cols-[1fr_22rem]">
                    <div className="space-y-3">
                        <JobMap
                            setup={setup}
                            jobs={jobs}
                            lines={lines.filter(({ path }) => path.length > 1)}
                            business={business}
                            selectedId={selectedId}
                            onSelect={setSelectedId}
                        />
                        <div role="status" className="text-sm">
                            {isSearching ? (
                                <p className="flex items-center gap-2">
                                    <Spinner aria-hidden="true" role="none" />
                                    Looking up the addresses
                                </p>
                            ) : (
                                map.failed && (
                                    <p>
                                        Google Maps did not answer, so some jobs
                                        are missing on the map.{' '}
                                        <button
                                            type="button"
                                            className="font-medium underline underline-offset-4"
                                            onClick={() =>
                                                router.reload({ only: ['map'] })
                                            }
                                        >
                                            Try again
                                        </button>
                                    </p>
                                )
                            )}
                        </div>
                        {selected && (
                            <section
                                aria-label="Chosen job"
                                className="space-y-1.5 panel p-4 text-sm"
                            >
                                <p className="font-medium">
                                    {selected.job.window},{' '}
                                    {selected.technician.name}
                                </p>
                                {selected.job.onTheWay && (
                                    <OnTheWayNote
                                        onTheWay={selected.job.onTheWay}
                                    />
                                )}
                                <p>
                                    <Link
                                        href={show(selected.job.id)}
                                        className="font-medium break-words underline-offset-4 hover:underline"
                                    >
                                        {selected.job.title}
                                    </Link>
                                    <span className="block break-words text-muted-foreground">
                                        {selected.job.customer}
                                    </span>
                                </p>
                                <p>{selected.job.address ?? 'No address'}</p>
                                {selected.job.canChange && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Change who does ${selected.job.title}, ${selected.job.window}`}
                                        onClick={() =>
                                            setSending({
                                                job: selected.job,
                                                technicianId:
                                                    selected.technician.id,
                                            })
                                        }
                                    >
                                        <UserRoundCog aria-hidden="true" />
                                        Change
                                    </Button>
                                )}
                            </section>
                        )}
                        <p className="text-xs text-muted-foreground">
                            The lines show the order of the jobs, not the roads.
                        </p>
                    </div>

                    {board.technicians.length === 0 ? (
                        <EmptyState title="There is nobody to show" />
                    ) : (
                        <div className="space-y-3">
                            {board.technicians.map((technician) => (
                                <MapTechnician
                                    key={technician.id}
                                    technician={technician}
                                    colour={technician.colour ?? NO_COLOUR}
                                    places={places}
                                    isShown={!hidden.includes(technician.id)}
                                    selectedId={selectedId}
                                    onToggle={(isShown) =>
                                        setHidden(
                                            isShown
                                                ? hidden.filter(
                                                      (id) =>
                                                          id !== technician.id,
                                                  )
                                                : [...hidden, technician.id],
                                        )
                                    }
                                    onSelect={setSelectedId}
                                />
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {sending && (
                <DispatchDialog
                    {...sending}
                    board={board}
                    isOnMap
                    onClose={() => setSending(null)}
                    onReturnFocus={() => heading.current?.focus()}
                />
            )}
        </>
    );
}

/** The jobs of a technician whose place is known, with their number of the day. */
function jobsOnMap(
    technician: DispatchTechnician,
    places: Map<number, MapPlace | null>,
): MapJob[] {
    return technician.jobs.flatMap((job, index) => {
        const place = places.get(job.id);

        return place
            ? [
                  {
                      id: job.id,
                      number: index + 1,
                      label: `${index + 1}. ${job.title}, ${job.window}, ${technician.name}`,
                      colour: technician.colour ?? NO_COLOUR,
                      position: toPosition(place),
                      isDone: job.status === 'completed',
                  },
              ]
            : [];
    });
}
