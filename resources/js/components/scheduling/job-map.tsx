import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';
import { foregroundFor } from '@/lib/colour-contrast';
import { loadGoogleMaps } from '@/lib/google-maps';
import type {
    GoogleMap,
    GoogleMapsLibrary,
    GoogleMarker,
    LatLng,
} from '@/lib/google-maps';
import type { MapSetup } from '@/types';

export type MapJob = {
    id: number;
    /** Its place in the day of the technician. */
    number: number;
    /** Read out, and shown next to the pointer. */
    label: string;
    colour: string;
    position: LatLng;
    isDone: boolean;
};

export type MapLine = { id: number; colour: string; path: LatLng[] };

type Drawn = { google: GoogleMapsLibrary; map: GoogleMap };

const CLOSE_UP = 14;
/** How far apart jobs at one address are drawn, in pixels. */
const SAME_PLACE_GAP = 34;

/**
 * Jobs on a Google map, with a line in the order of the day (DES-0041). What
 * it shows is also in the list next to it.
 */
export function JobMap({
    setup,
    jobs,
    lines,
    business,
    selectedId,
    onSelect,
}: {
    setup: MapSetup;
    jobs: MapJob[];
    lines: MapLine[];
    business: LatLng | null;
    selectedId: number | null;
    onSelect: (jobId: number) => void;
}) {
    const canvas = useRef<HTMLDivElement>(null);
    const markers = useRef(new Map<number, GoogleMarker>());
    const [drawn, setDrawn] = useState<Drawn | null>(null);
    const [problem, setProblem] = useState<'blocked' | 'refused' | null>(null);
    const { resolvedAppearance } = useAppearance();
    const select = useEffectEvent(onSelect);
    // Only what is drawn: the same day read again must not move the map.
    const content = JSON.stringify({ jobs, lines, business });

    const draw = useEffectEvent((google: GoogleMapsLibrary) => {
        if (canvas.current === null) {
            return;
        }

        setDrawn({
            google,
            map: new google.Map(canvas.current, {
                mapId: setup.mapId,
                center: { lat: 0, lng: 0 },
                zoom: 2,
                colorScheme: resolvedAppearance === 'dark' ? 'DARK' : 'LIGHT',
                streetViewControl: false,
                mapTypeControl: false,
            }),
        });
    });

    useEffect(() => {
        let isGone = false;

        window.gm_authFailure = () => setProblem('refused');
        loadGoogleMaps(setup.browserKey).then(
            (google) => !isGone && draw(google),
            () => !isGone && setProblem('blocked'),
        );

        return () => {
            isGone = true;
            delete window.gm_authFailure;
        };
    }, [setup.browserKey]);

    useEffect(() => {
        if (drawn === null) {
            return;
        }

        const { google, map } = drawn;
        const shown = JSON.parse(content) as {
            jobs: MapJob[];
            lines: MapLine[];
            business: LatLng | null;
        };
        const byJob = markers.current;
        const atPlace = new Map<string, number>();
        const drawnLines = shown.lines.map(
            ({ colour, path }) =>
                new google.Polyline({
                    map,
                    path,
                    strokeColor: colour,
                    strokeOpacity: 0.7,
                    strokeWeight: 3,
                    clickable: false,
                }),
        );

        for (const job of shown.jobs) {
            const place = `${job.position.lat},${job.position.lng}`;
            const before = atPlace.get(place) ?? 0;
            const marker = new google.AdvancedMarkerElement({
                map,
                position: job.position,
                title: job.label,
                gmpClickable: true,
                zIndex: job.number,
                anchorLeft: `calc(-50% + ${before * SAME_PLACE_GAP}px)`,
            });

            atPlace.set(place, before + 1);
            marker.append(pin(job));
            marker.addEventListener('gmp-click', () => select(job.id));
            byJob.set(job.id, marker);
        }

        const home =
            shown.business &&
            new google.AdvancedMarkerElement({
                map,
                position: shown.business,
                title: 'Your business',
                gmpClickable: false,
                zIndex: 0,
            });

        home?.append(businessPin());

        return () => {
            drawnLines.forEach((line) => line.setMap(null));
            byJob.forEach((marker) => (marker.map = null));
            byJob.clear();

            if (home) {
                home.map = null;
            }
        };
    }, [drawn, content]);

    const places = JSON.stringify([
        ...jobs.map(({ position }) => position),
        ...(business ? [business] : []),
    ]);

    useEffect(() => {
        const positions = JSON.parse(places) as LatLng[];

        if (drawn === null || positions.length === 0) {
            return;
        }

        const { google, map } = drawn;
        const isOnePlace = positions.every(
            ({ lat, lng }) =>
                lat === positions[0].lat && lng === positions[0].lng,
        );

        if (isOnePlace) {
            map.setCenter(positions[0]);
            map.setZoom(CLOSE_UP);
        } else {
            const bounds = new google.LatLngBounds();

            positions.forEach((position) => bounds.extend(position));
            map.fitBounds(bounds, 56);
        }
    }, [drawn, places]);

    useEffect(() => {
        const job = (JSON.parse(content) as { jobs: MapJob[] }).jobs.find(
            ({ id }) => id === selectedId,
        );
        const marker = job && markers.current.get(job.id);

        if (!drawn || !job || !marker) {
            return;
        }

        marker.zIndex = 1000;
        marker.dataset.selected = 'true';
        drawn.map.panTo(job.position);

        return () => {
            marker.zIndex = job.number;
            delete marker.dataset.selected;
        };
    }, [drawn, content, selectedId]);

    if (problem !== null) {
        return (
            <EmptyState
                title="The map cannot be shown"
                description={
                    problem === 'refused'
                        ? 'Google did not accept the key for the website. Somebody who manages the connections has to check that it allows the address of this CRM and the Maps JavaScript API.'
                        : 'The browser did not load Google Maps. Load the page again. If that does not help, look for something that blocks it, such as an ad blocker.'
                }
            >
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => window.location.reload()}
                >
                    Load again
                </Button>
            </EmptyState>
        );
    }

    return (
        <section
            aria-label="Map of the jobs"
            className="h-80 overflow-hidden rounded-2xl border bg-muted md:h-[36rem]"
        >
            <div ref={canvas} className="size-full" />
        </section>
    );
}

function pin(job: MapJob): HTMLElement {
    const element = document.createElement('div');

    element.className =
        'grid size-8 place-items-center rounded-full border-2 border-white text-sm font-semibold shadow-md transition-transform in-data-[selected=true]:scale-140';
    element.style.backgroundColor = job.colour;
    element.style.color = foregroundFor(job.colour);
    element.style.opacity = job.isDone ? '0.65' : '1';
    element.textContent = String(job.number);

    return element;
}

function businessPin(): HTMLElement {
    const element = document.createElement('div');

    element.className =
        'rounded-md border-2 border-white bg-zinc-900 px-2 py-1 text-xs font-semibold text-white shadow-md';
    element.textContent = 'Start';

    return element;
}
