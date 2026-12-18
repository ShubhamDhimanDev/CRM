import { useBrand } from '@/hooks/use-brand';
import { cn } from '@/lib/utils';

type AppLogoIconProps = {
    /** Size classes, for example `size-8`; the mark is always square. */
    className?: string;
    /** Accessible name; leave empty when the brand name is shown next to it. */
    label?: string;
};

/**
 * The brand's square mark: the uploaded icon, else a neutral monogram of the
 * brand name on the primary colour (no starter-kit or vendor logo).
 */
export default function AppLogoIcon({ className, label }: AppLogoIconProps) {
    const { name, iconUrl } = useBrand();

    if (iconUrl) {
        return (
            <img
                src={iconUrl}
                alt={label ?? ''}
                className={cn(
                    'aspect-square shrink-0 rounded-md object-contain',
                    className,
                )}
            />
        );
    }

    return (
        <span
            role={label ? 'img' : undefined}
            aria-label={label}
            aria-hidden={label ? undefined : true}
            className={cn(
                '@container flex aspect-square shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground',
                className,
            )}
        >
            <span className="text-[length:55cqw] leading-none font-semibold">
                {Array.from(name.trim())[0]?.toUpperCase() ?? ''}
            </span>
        </span>
    );
}
