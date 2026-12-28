import { Navigation, Phone } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Props = {
    title: string;
    directionsUrl: string | null;
    phone: string | null;
};

/** Directions to a job and a call to its customer, large enough for a thumb. */
export function JobContactButtons({ title, directionsUrl, phone }: Props) {
    return (
        <>
            {directionsUrl && (
                <Button variant="outline" className="flex-1" asChild>
                    <a
                        href={directionsUrl}
                        target="_blank"
                        rel="noreferrer"
                        aria-label={`Navigate to ${title}`}
                    >
                        <Navigation aria-hidden="true" />
                        Navigate
                    </a>
                </Button>
            )}
            {phone && (
                <Button variant="outline" className="flex-1" asChild>
                    <a
                        href={`tel:${phone.replaceAll(/[^\d+]/g, '')}`}
                        aria-label={`Call the customer of ${title}, ${phone}`}
                    >
                        <Phone aria-hidden="true" />
                        Call
                    </a>
                </Button>
            )}
        </>
    );
}
