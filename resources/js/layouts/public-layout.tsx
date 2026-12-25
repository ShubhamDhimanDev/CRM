import { BrandLogo } from '@/components/brand/brand-logo';
import { useBrand } from '@/hooks/use-brand';

/**
 * Pages a customer opens from a link, without signing in: the brand and the
 * content, no menus and no link into the app.
 */
export default function PublicLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const { name } = useBrand();

    return (
        <div className="flex min-h-svh flex-col bg-background">
            <header className="border-b">
                <div className="mx-auto flex h-16 w-full max-w-3xl items-center px-4 sm:px-6">
                    <BrandLogo
                        className="h-9 w-auto max-w-48"
                        fallback={
                            <span className="truncate text-lg font-semibold">
                                {name}
                            </span>
                        }
                    />
                </div>
            </header>

            <main className="mx-auto w-full max-w-3xl flex-1 px-4 py-8 sm:px-6">
                {children}
            </main>
        </div>
    );
}
