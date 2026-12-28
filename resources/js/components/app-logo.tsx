import AppLogoIcon from '@/components/app-logo-icon';
import { BrandLogo } from '@/components/brand/brand-logo';
import { useBrand } from '@/hooks/use-brand';

/** The brand in the top bar: the uploaded logo, else the mark and the name. */
export default function AppLogo() {
    const { name, logoUrl } = useBrand();

    if (logoUrl) {
        return <BrandLogo className="h-9 w-auto max-w-44 object-left" />;
    }

    return (
        <>
            <AppLogoIcon className="size-9" />
            <span className="truncate font-display text-lg leading-tight font-medium">
                {name}
            </span>
        </>
    );
}
