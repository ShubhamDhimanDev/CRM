import { Form, Link } from '@inertiajs/react';
import SyncController from '@/actions/App/Modules/Accounting/Http/Controllers/SyncController';
import { show } from '@/actions/App/Modules/Billing/Http/Controllers/InvoiceController';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { AccountingOverview } from '@/types';

/** How the sync is doing, and the invoices somebody has to look at. */
export function SyncOverview({
    overview: { synced, due, problems, listed },
    canRun,
}: {
    overview: AccountingOverview;
    canRun: boolean;
}) {
    return (
        <section
            aria-labelledby="sync-overview"
            className="space-y-4 panel p-4 text-sm"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 id="sync-overview" className="font-medium">
                        How it is going
                    </h3>
                    <p className="text-muted-foreground">
                        {`Invoices up to date: ${synced}. Still to send or check: ${due}. With a problem: ${problems}.`}
                    </p>
                </div>
                {canRun && (
                    <Form
                        action={SyncController()}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Send now
                            </Button>
                        )}
                    </Form>
                )}
            </div>

            {listed.length > 0 && (
                <ul className="divide-y">
                    {listed.map((problem) => (
                        <li key={problem.invoiceId} className="space-y-1 py-3">
                            <p>
                                <Link
                                    href={show(problem.invoiceId)}
                                    className="font-medium underline underline-offset-4"
                                >
                                    {problem.number ?? 'Invoice'}
                                </Link>
                                {` · ${problem.statusLabel}`}
                            </p>
                            {problem.message && (
                                <p className="break-words text-muted-foreground">
                                    {problem.message}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {problems > listed.length && (
                <p className="text-muted-foreground">
                    {`The latest ${listed.length} are shown.`}
                </p>
            )}
        </section>
    );
}
