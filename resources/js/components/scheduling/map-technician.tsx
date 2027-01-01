import { MapPinOff } from 'lucide-react';
import { RouteLink } from '@/components/scheduling/route-link';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { DispatchTechnician, MapPlace } from '@/types';

/** The day of one technician next to the map. */
export function MapTechnician({
    technician,
    colour,
    places,
    isShown,
    selectedId,
    onToggle,
    onSelect,
}: {
    technician: DispatchTechnician;
    colour: string;
    /** By job; a job that is not in it was not looked up yet. */
    places: Map<number, MapPlace | null>;
    isShown: boolean;
    selectedId: number | null;
    onToggle: (isShown: boolean) => void;
    onSelect: (jobId: number) => void;
}) {
    const { jobs, route } = technician;
    const id = `map-technician-${technician.id}`;

    return (
        <section aria-labelledby={`${id}-name`} className="space-y-2 panel p-4">
            <div className="flex items-center gap-2">
                <Checkbox
                    id={id}
                    checked={isShown}
                    disabled={jobs.length === 0}
                    onCheckedChange={(checked) => onToggle(checked === true)}
                />
                <span
                    aria-hidden="true"
                    className="size-4 shrink-0 rounded-full border"
                    style={{ backgroundColor: colour }}
                />
                <h2 id={`${id}-name`} className="min-w-0 flex-1">
                    <Label htmlFor={id} className="break-words">
                        {technician.name}
                    </Label>
                </h2>
                <span className="text-xs text-muted-foreground">
                    {jobs.length === 1 ? '1 job' : `${jobs.length} jobs`}
                </span>
            </div>

            {isShown && jobs.length > 0 && (
                <>
                    <ol className="space-y-1.5">
                        {jobs.map((job, index) => {
                            const note = placeNote(
                                job.address,
                                places.get(job.id),
                            );

                            return (
                                <li key={job.id}>
                                    <button
                                        type="button"
                                        aria-pressed={job.id === selectedId}
                                        onClick={() => onSelect(job.id)}
                                        className={cn(
                                            'flex w-full gap-2 rounded-xl bg-well px-3 py-2 text-left text-sm transition-colors outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                            job.id === selectedId &&
                                                'bg-accent',
                                        )}
                                    >
                                        <span className="font-semibold tabular-nums">
                                            {index + 1}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="flex flex-wrap items-center justify-between gap-2 font-medium">
                                                {job.window}
                                                {job.status === 'completed' && (
                                                    <Badge variant="outline">
                                                        Done
                                                    </Badge>
                                                )}
                                            </span>
                                            <span className="block break-words">
                                                {job.title}
                                            </span>
                                            {note && (
                                                <span className="flex gap-1.5 text-xs text-muted-foreground">
                                                    <MapPinOff
                                                        aria-hidden="true"
                                                        className="mt-0.5 size-3 shrink-0"
                                                    />
                                                    {note}
                                                </span>
                                            )}
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ol>
                    {route && (
                        <RouteLink
                            route={route}
                            label={`Open the route of ${technician.name} in Google Maps`}
                        />
                    )}
                </>
            )}
        </section>
    );
}

/** Why a job is not where it should be on the map. */
function placeNote(
    address: string | null,
    place: MapPlace | null | undefined,
): string | null {
    if (address === null) {
        return 'Not on the map: no address';
    }

    if (place === undefined) {
        return null;
    }

    if (place === null) {
        return 'Not on the map: address not found';
    }

    return place.isExact ? null : 'Only roughly: address not found exactly';
}
