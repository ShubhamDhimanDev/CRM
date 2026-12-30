import { usePage } from '@inertiajs/react';
import { BrandLogo } from '@/components/brand/brand-logo';
import { useBrand } from '@/hooks/use-brand';

/**
 * Pages a customer opens from a link, without signing in: the brand and the
 * content, no menus, and no link into the app but the
 * one to the customer portal.
 */
export default function PublicLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { name } = useBrand();
    const { portalUrl } = usePage().props;

    return (
        <div className="min-h-svh md:p-6">
            <div className="mx-auto flex min-h-svh w-full max-w-4xl flex-col bg-background md:min-h-[calc(100svh-3rem)] md:rounded-3xl">
                <header className="flex h-20 items-center justify-between gap-4 px-4 sm:px-8 md:h-24">
                    <BrandLogo
                        className="h-10 w-auto max-w-56"
                        fallback={
                            <span className="truncate text-display text-3xl">
                                {name}
                            </span>
                        }
                    />
                    {portalUrl && (
                        <a
                            href={portalUrl}
                            className="shrink-0 text-sm underline underline-offset-4"
                        >
                            Your account
                        </a>
                    )}
                </header>

                <main className="w-full flex-1 animate-rise-in px-4 pb-10 sm:px-8">
                    {children}
                </main>
            </div>
        </div>
    );
}
