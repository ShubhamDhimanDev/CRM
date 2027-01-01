/**
 * Loads Google's map script and describes the part of it that the CRM uses
 * (DES-0041). https://developers.google.com/maps/documentation/javascript
 */

export type LatLng = { lat: number; lng: number };

export type GoogleMap = {
    fitBounds: (bounds: LatLngBounds, padding?: number) => void;
    panTo: (position: LatLng) => void;
    setCenter: (position: LatLng) => void;
    setZoom: (zoom: number) => void;
};

type LatLngBounds = { extend: (position: LatLng) => LatLngBounds };

export type GoogleMarker = HTMLElement & {
    map: GoogleMap | null;
    zIndex: number | null;
};

type GoogleLine = { setMap: (map: GoogleMap | null) => void };

export type GoogleMapsLibrary = {
    Map: new (
        element: HTMLElement,
        options: {
            mapId: string;
            center: LatLng;
            zoom: number;
            colorScheme: 'LIGHT' | 'DARK';
            streetViewControl: boolean;
            mapTypeControl: boolean;
        },
    ) => GoogleMap;
    Polyline: new (options: {
        map: GoogleMap;
        path: LatLng[];
        strokeColor: string;
        strokeOpacity: number;
        strokeWeight: number;
        clickable: boolean;
    }) => GoogleLine;
    LatLngBounds: new () => LatLngBounds;
    AdvancedMarkerElement: new (options: {
        map: GoogleMap;
        position: LatLng;
        title: string;
        gmpClickable: boolean;
        zIndex: number;
        anchorLeft?: string;
    }) => GoogleMarker;
};

declare global {
    interface Window {
        google?: {
            maps: {
                importLibrary: (
                    name: 'core' | 'maps' | 'marker',
                ) => Promise<Partial<GoogleMapsLibrary>>;
            };
        };
        /** Google calls this once its script is ready. */
        crmMapReady?: () => void;
        /** Google calls this when it refuses the key. */
        gm_authFailure?: () => void;
    }
}

let library: Promise<GoogleMapsLibrary> | null = null;

/** Rejects when the browser cannot load the script; a later call tries again. */
export function loadGoogleMaps(browserKey: string): Promise<GoogleMapsLibrary> {
    library ??= loadScript(browserKey)
        .then(() =>
            Promise.all(
                (['core', 'maps', 'marker'] as const).map((name) =>
                    window.google!.maps.importLibrary(name),
                ),
            ),
        )
        .then(
            ([core, maps, marker]) =>
                ({ ...core, ...maps, ...marker }) as GoogleMapsLibrary,
        )
        .catch((error: unknown) => {
            library = null;

            throw error;
        });

    return library;
}

function loadScript(browserKey: string): Promise<void> {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const query = new URLSearchParams({
            key: browserKey,
            v: 'quarterly',
            loading: 'async',
            callback: 'crmMapReady',
        });

        window.crmMapReady = () => resolve();
        script.async = true;
        script.src = `https://maps.googleapis.com/maps/api/js?${query}`;
        script.onerror = () => {
            script.remove();
            reject(new Error('The map script was not loaded.'));
        };
        document.head.append(script);
    });
}
