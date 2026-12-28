import { Route } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { JobRoute } from '@/types';

/** Opens the jobs of a day as one route in Google Maps. */
export function RouteLink({
    route,
    label,
}: {
    route: JobRoute;
    label: string;
}) {
    return (
        <div className="space-y-1">
            <Button variant="outline" size="sm" asChild>
                <a
                    href={route.url}
                    target="_blank"
                    rel="noreferrer"
                    aria-label={label}
                >
                    <Route aria-hidden="true" />
                    {route.stops === 1
                        ? 'Route, 1 stop'
                        : `Route, ${route.stops} stops`}
                </a>
            </Button>
            {route.leftOut > 0 && (
                <p className="text-xs text-muted-foreground">
                    {route.leftOut === 1
                        ? '1 more job is not on the route: it has no address or does not fit.'
                        : `${route.leftOut} more jobs are not on the route: they have no address or do not fit.`}
                </p>
            )}
        </div>
    );
}
