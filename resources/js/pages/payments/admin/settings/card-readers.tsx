import { Deferred, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { index as connectionsIndex } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { FormField } from '@/components/admin/form-field';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, fieldError } from '@/lib/form-errors';
import type {
    CardReader,
    CardReaderSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

const NAME_MAX = 60;

type FoundReader = CardReader & { isOnline: boolean | null };

type FoundReaders = {
    readers: FoundReader[];
    /** Why the provider could not be asked. */
    error: string | null;
};

type Props = SettingsSectionPageProps<CardReaderSettingsValues> & {
    /** Null while no provider with card readers is connected. */
    provider: string | null;
    /** Asked from the provider after the page opened. */
    found?: FoundReaders | null;
};

/** Which card readers staff may use (DES-0040). */
export default function CardReaderSettings({
    section,
    values,
    provider,
    found,
}: Props) {
    useAdminBreadcrumbs(
        section.label,
        edit({ module: section.module, section: section.slug }),
    );

    return (
        <>
            <SettingsPageHeader section={section} />
            {provider === null ? (
                <EmptyState
                    title="No payment provider is connected"
                    description="Connect Stripe first. Then choose here which card readers your staff use."
                >
                    <Button asChild>
                        <Link href={connectionsIndex()}>Go to connections</Link>
                    </Button>
                </EmptyState>
            ) : (
                <Deferred
                    data="found"
                    fallback={
                        <div className="space-y-3">
                            <Skeleton className="h-16 w-full" />
                            <Skeleton className="h-16 w-full" />
                        </div>
                    }
                >
                    <ReadersForm
                        section={section}
                        values={values}
                        provider={provider}
                        found={found ?? { readers: [], error: null }}
                    />
                </Deferred>
            )}
        </>
    );
}

function ReadersForm({
    section,
    values,
    provider,
    found,
}: Pick<Props, 'section' | 'values'> & {
    provider: string;
    found: FoundReaders;
}) {
    const form = useForm<CardReaderSettingsValues>({
        readers: values.readers,
    });
    const chosen = form.data.readers;
    // One that was chosen earlier and is gone stays here, so it can be switched off.
    const readers: (FoundReader & { isGone?: boolean })[] = [
        ...found.readers,
        ...values.readers
            .filter(({ id }) => !found.readers.some((one) => one.id === id))
            .map((reader) => ({
                ...reader,
                isOnline: null,
                isGone: found.error === null,
            })),
    ];

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(update({ module: section.module, section: section.slug }), {
            preserveScroll: true,
        });
    }

    function toggle(reader: CardReader, isOn: boolean) {
        form.setData(
            'readers',
            isOn
                ? [
                      ...chosen,
                      {
                          id: reader.id,
                          name: (reader.name || 'Card reader').slice(
                              0,
                              NAME_MAX,
                          ),
                      },
                  ]
                : chosen.filter(({ id }) => id !== reader.id),
        );
    }

    return (
        <form onSubmit={submit} className="space-y-6">
            {found.error && (
                <Alert variant="destructive">
                    <AlertDescription>{found.error}</AlertDescription>
                </Alert>
            )}

            {readers.length === 0 && !found.error ? (
                <EmptyState
                    title={`No card reader found in ${provider}`}
                    description={`Register your reader under Terminal in the ${provider} dashboard, then open this page again. It needs a screen and its own internet connection, such as the Stripe Reader S700 or the BBPOS WisePOS E.`}
                />
            ) : (
                <ul className="divide-y panel" aria-label="Card readers">
                    {readers.map((reader) => {
                        const position = chosen.findIndex(
                            ({ id }) => id === reader.id,
                        );

                        return (
                            <ReaderRow
                                key={reader.id}
                                reader={reader}
                                name={
                                    position < 0 ? null : chosen[position].name
                                }
                                error={fieldError(
                                    form.errors,
                                    `readers.${position}.name`,
                                )}
                                onToggle={(isOn) => toggle(reader, isOn)}
                                onRename={(name) =>
                                    form.setData(
                                        'readers',
                                        chosen.map((one) =>
                                            one.id === reader.id
                                                ? { ...one, name }
                                                : one,
                                        ),
                                    )
                                }
                            />
                        );
                    })}
                </ul>
            )}
            <InputError
                role="alert"
                message={fieldError(form.errors, 'readers')}
            />

            {readers.length > 0 && (
                <>
                    <p className="text-sm text-muted-foreground">
                        While a reader is on here, unpaid invoices have the
                        button Take card payment. When all are off, the button
                        is gone.
                    </p>
                    <SettingsFormFooter processing={form.processing} />
                </>
            )}
        </form>
    );
}

function ReaderRow({
    reader,
    name,
    error,
    onToggle,
    onRename,
}: {
    reader: FoundReader & { isGone?: boolean };
    /** Null while staff do not use it. */
    name: string | null;
    error?: string;
    onToggle: (isOn: boolean) => void;
    onRename: (name: string) => void;
}) {
    const switchId = `reader-${reader.id}`;
    const nameId = `${switchId}-name`;

    return (
        <li className="space-y-3 px-4 py-3">
            <div className="flex flex-wrap items-center gap-3">
                <Switch
                    id={switchId}
                    checked={name !== null}
                    onCheckedChange={onToggle}
                />
                <Label htmlFor={switchId} className="min-w-0 break-words">
                    {reader.name || reader.id}
                </Label>
                {reader.isGone && (
                    <Badge variant="destructive">Not found any more</Badge>
                )}
                {reader.isOnline !== null && (
                    <Badge variant={reader.isOnline ? 'secondary' : 'outline'}>
                        {reader.isOnline ? 'Online' : 'Offline'}
                    </Badge>
                )}
            </div>
            {name !== null && (
                <FormField id={nameId} label="Name for the staff" error={error}>
                    <Input
                        {...controlProps(nameId, error)}
                        className="max-w-sm"
                        maxLength={NAME_MAX}
                        required
                        value={name}
                        onChange={(event) => onRename(event.target.value)}
                    />
                </FormField>
            )}
        </li>
    );
}
