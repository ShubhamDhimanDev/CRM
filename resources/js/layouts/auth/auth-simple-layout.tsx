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
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 p-4 md:p-10">
            <div className="w-full max-w-md animate-rise-in rounded-3xl bg-card p-7 text-card-foreground shadow-floating sm:p-10">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            <div className="mb-3 flex h-12 items-center justify-center">
                                <BrandLogo
                                    className="h-12 w-auto max-w-56"
                                    fallback={
                                        <AppLogoIcon
                                            className="size-12"
                                            label={name}
                                        />
                                    }
                                />
                            </div>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-display text-3xl">{title}</h1>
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
