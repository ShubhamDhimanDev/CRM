import AppLogoIcon from '@/components/app-logo-icon';
import { BrandLogo } from '@/components/brand/brand-logo';
import { useBrand } from '@/hooks/use-brand';

/**
 * The brand in the sidebar and header: the uploaded logo (the square mark
 * when the sidebar is collapsed to icons), else the mark and the name.
 */
export default function AppLogo() {
    const { name, logoUrl } = useBrand();

    if (logoUrl) {
        return (
            <>
                <span className="hidden size-8 shrink-0 group-data-[collapsible=icon]:block">
                    <AppLogoIcon className="size-8" label={name} />
                </span>
                <span className="flex h-8 min-w-0 items-center group-data-[collapsible=icon]:hidden">
                    <BrandLogo className="h-8 w-auto max-w-40 object-left" />
                </span>
            </>
        );
    }

    return (
        <>
            <AppLogoIcon className="size-8" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
