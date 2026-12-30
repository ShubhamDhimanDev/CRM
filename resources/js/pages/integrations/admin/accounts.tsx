import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { index as connectionsIndex } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import {
    index,
    store,
} from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ProviderAccountController';
import { edit } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ProviderAppController';
import { redirect } from '@/actions/App/Modules/Integrations/Http/Controllers/OAuthController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem, ProviderAccountsPageProps } from '@/types';

/** With more accounts than this, a box narrows the list. */
const SHOWN_WITHOUT_FILTER = 10;

/** Chooses what to connect after the sign-in, such as a Facebook page. */
export default function ProviderAccounts({
    provider,
    accounts,
    connectedId,
}: ProviderAccountsPageProps) {
    const noun = provider.accountNoun;
    const aNoun = `${/^[aeiou]/.test(noun) ? 'an' : 'a'} ${noun}`;
    const title = `Choose ${aNoun}`;
    const [filter, setFilter] = useState('');
    const form = useForm({
        account: accounts.some(({ id }) => id === connectedId)
            ? connectedId
            : accounts.length === 1
              ? accounts[0].id
              : null,
    });
    const term = filter.trim().toLowerCase();
    // The chosen one stays in sight, so it is clear what gets connected.
    const shown = accounts.filter(
        ({ id, name }) =>
            id === form.data.account ||
            id === term ||
            name.toLowerCase().includes(term),
    );
    const isReplacing =
        connectedId !== null &&
        form.data.account !== null &&
        form.data.account !== connectedId;

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Connections', href: connectionsIndex() },
            { title: provider.label, href: edit(provider.key) },
            { title, href: index(provider.key) },
        ],
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(store(provider.key), { preserveScroll: true });
    }

    return (
        <>
            <Head title={title} />
            <Heading
                variant="small"
                title={title}
                description={`You are signed in at ${provider.label}. Nothing is connected until you choose.`}
            />

            {accounts.length === 0 ? (
                <EmptyState
                    title={`No ${noun}s found`}
                    description={`${provider.label} shows no ${noun} you manage. Sign in with an account that manages the ${noun}, and allow the CRM to use it.`}
                >
                    <Button asChild>
                        <a href={redirect.url(provider.key)}>Sign in again</a>
                    </Button>
                </EmptyState>
            ) : (
                <form onSubmit={submit} className="space-y-6">
                    {accounts.length > SHOWN_WITHOUT_FILTER && (
                        <div className="grid gap-2">
                            <Label htmlFor="account-filter">
                                {`Find ${aNoun}`}
                            </Label>
                            <Input
                                id="account-filter"
                                type="search"
                                value={filter}
                                onChange={(event) =>
                                    setFilter(event.target.value)
                                }
                                onKeyDown={(event) => {
                                    // Enter in this box must not connect.
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                    }
                                }}
                            />
                            <p role="status" className="sr-only">
                                {shown.length} shown
                            </p>
                        </div>
                    )}

                    <fieldset
                        className="space-y-2"
                        aria-describedby={
                            form.errors.account ? 'account-error' : undefined
                        }
                    >
                        <legend className="sr-only">{title}</legend>
                        {shown.map((account) => (
                            <label
                                key={account.id}
                                className={cn(
                                    'flex min-w-0 cursor-pointer items-start gap-2 rounded-xl border border-input bg-card px-3.5 py-2.5 text-sm has-focus-visible:ring-2 has-focus-visible:ring-ring',
                                    form.data.account === account.id &&
                                        'border-primary bg-muted',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="account"
                                    className="mt-0.5 size-4 shrink-0 accent-primary"
                                    checked={form.data.account === account.id}
                                    onChange={() =>
                                        form.setData('account', account.id)
                                    }
                                    required
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium break-words">
                                        {account.name}
                                    </span>
                                    <span className="block text-muted-foreground">
                                        {account.id}
                                    </span>
                                </span>
                                {account.id === connectedId && (
                                    <Badge variant="secondary">
                                        Connected now
                                    </Badge>
                                )}
                            </label>
                        ))}
                    </fieldset>

                    <InputError
                        id="account-error"
                        role="alert"
                        message={form.errors.account}
                    />
                    {isReplacing && (
                        <p role="status" className="text-sm">
                            {`This ${noun} replaces the one connected now, which the CRM then stops using.`}
                        </p>
                    )}

                    <div className="flex gap-2">
                        <Button
                            type="submit"
                            disabled={
                                form.processing || form.data.account === null
                            }
                        >
                            {form.processing && <Spinner />}
                            {`Connect ${noun}`}
                        </Button>
                        <Button variant="secondary" asChild>
                            <Link href={edit(provider.key)}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            )}
        </>
    );
}
