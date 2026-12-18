import { Head, Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { BrandLogo } from '@/components/brand/brand-logo';
import { Button } from '@/components/ui/button';
import { useBrand } from '@/hooks/use-brand';
import { dashboard, login, register } from '@/routes';

/**
 * The public landing page: the install's brand and the way in. It carries
 * no starter-kit or vendor content, so it suits any brand (ADR-0004).
 */
export default function Welcome() {
    const { auth } = usePage().props;
    const { name } = useBrand();

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-svh flex-col bg-background text-foreground">
                <header className="flex w-full justify-end gap-2 p-6">
                    {auth.user ? (
                        <Button asChild variant="outline">
                            <Link href={dashboard()}>Dashboard</Link>
                        </Button>
                    ) : (
                        <>
                            <Button asChild variant="ghost">
                                <Link href={login()}>Log in</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={register()}>Register</Link>
                            </Button>
                        </>
                    )}
                </header>

                <main className="flex flex-1 flex-col items-center justify-center gap-6 px-6 pb-24 text-center">
                    <BrandLogo
                        className="h-16 w-auto max-w-xs"
                        fallback={<AppLogoIcon className="size-16" />}
                    />
                    <div className="space-y-2">
                        <h1 className="text-3xl font-semibold tracking-tight">
                            {name}
                        </h1>
                        <p className="text-muted-foreground">
                            {auth.user
                                ? 'Welcome back.'
                                : 'Sign in to continue.'}
                        </p>
                    </div>
                    <Button asChild size="lg">
                        <Link href={auth.user ? dashboard() : login()}>
                            {auth.user ? 'Go to the dashboard' : 'Log in'}
                        </Link>
                    </Button>
                </main>
            </div>
        </>
    );
}
