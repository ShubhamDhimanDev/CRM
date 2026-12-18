import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { BrandLogo } from '@/components/brand/brand-logo';
import { useBrand } from '@/hooks/use-brand';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = useBrand();

    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            <div className="mb-1 flex h-9 items-center justify-center">
                                <BrandLogo
                                    className="h-9 w-auto max-w-48"
                                    fallback={
                                        <AppLogoIcon
                                            className="size-9"
                                            label={name}
                                        />
                                    }
                                />
                            </div>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
