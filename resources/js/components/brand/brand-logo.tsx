import type { ReactNode } from 'react';
import { useBrand } from '@/hooks/use-brand';
import { cn } from '@/lib/utils';

type BrandLogoProps = {
    /** Size classes for the image, for example `h-9 w-auto max-w-48`. */
    className?: string;
    /** Shown while no logo is uploaded. */
    fallback?: ReactNode;
};

/**
 * The brand's wide logo, with the dark-mode logo swapped in when there is
 * one. The dark-mode logo only overrides the logo; without a logo the
 * fallback shows.
 */
export function BrandLogo({ className, fallback = null }: BrandLogoProps) {
    const { name, logoUrl, logoDarkUrl } = useBrand();

    if (!logoUrl) {
        return fallback;
    }

    const imageClassName = cn('object-contain', className);

    if (!logoDarkUrl || logoDarkUrl === logoUrl) {
        return <img src={logoUrl} alt={name} className={imageClassName} />;
    }

    return (
        <>
            <img
                src={logoUrl}
                alt={name}
                className={cn(imageClassName, 'dark:hidden')}
            />
            <img
                src={logoDarkUrl}
                alt={name}
                className={cn(imageClassName, 'hidden dark:block')}
            />
        </>
    );
}
