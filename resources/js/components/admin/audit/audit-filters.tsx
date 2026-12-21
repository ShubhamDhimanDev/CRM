import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/AuditLogController';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { AuditFilterOptions, AuditFilters as Filters } from '@/types';

const ANY = 'any';

type Props = {
    filters: Filters;
    options: AuditFilterOptions;
    timezone: string;
};

/** The filters that are set, as the query string of the audit log. */
export function auditQuery(filters: Partial<Filters>) {
    return Object.fromEntries(
        Object.entries(filters).filter(
            (entry): entry is [string, string | number] => Boolean(entry[1]),
        ),
    );
}

function FilterSelect({
    id,
    label,
    anyLabel,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    anyLabel: string;
    value: string | null;
    options: { value: string; label: string }[];
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                value={value ?? ANY}
                onValueChange={(chosen) =>
                    onChange(chosen === ANY ? null : chosen)
                }
            >
                <SelectTrigger id={id} className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ANY}>{anyLabel}</SelectItem>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

/** Filters of the audit log, kept in the page address. */
export function AuditFilters({ filters, options, timezone }: Props) {
    const [draft, setDraft] = useState(filters);
    const hasFilters = Object.values(filters).some(Boolean);

    function change(changes: Partial<Filters>) {
        setDraft((current) => ({ ...current, ...changes }));
    }

    return (
        <form
            role="search"
            aria-label="Filter the audit log"
            className="grid gap-4 rounded-lg border p-4"
            onSubmit={(event) => {
                event.preventDefault();
                router.visit(index({ query: auditQuery(draft) }), {
                    preserveState: true,
                    preserveScroll: true,
                });
            }}
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <FilterSelect
                    id="audit-user"
                    label="Made by"
                    anyLabel="Anyone"
                    value={draft.user === null ? null : String(draft.user)}
                    options={options.users.map(({ id, name }) => ({
                        value: String(id),
                        label: name,
                    }))}
                    onChange={(value) =>
                        change({ user: value === null ? null : Number(value) })
                    }
                />
                <FilterSelect
                    id="audit-type"
                    label="Record type"
                    anyLabel="Everything"
                    value={draft.type}
                    options={options.types}
                    onChange={(type) => change({ type, record: null })}
                />
                <FilterSelect
                    id="audit-event"
                    label="What happened"
                    anyLabel="Anything"
                    value={draft.event}
                    options={options.events}
                    onChange={(event) => change({ event })}
                />
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                    <Label htmlFor="audit-from">From</Label>
                    <Input
                        id="audit-from"
                        type="date"
                        value={draft.from ?? ''}
                        max={draft.until ?? undefined}
                        onChange={(event) =>
                            change({ from: event.target.value || null })
                        }
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="audit-until">Until</Label>
                    <Input
                        id="audit-until"
                        type="date"
                        value={draft.until ?? ''}
                        min={draft.from ?? undefined}
                        onChange={(event) =>
                            change({ until: event.target.value || null })
                        }
                    />
                </div>
                <div className="flex items-end gap-2">
                    <Button type="submit" variant="secondary">
                        Filter
                    </Button>
                    {hasFilters && (
                        <Button variant="ghost" asChild>
                            <Link href={index()}>Clear</Link>
                        </Button>
                    )}
                </div>
            </div>
            <p className="text-sm text-muted-foreground">
                Days and times are in {timezone} time.
            </p>
        </form>
    );
}
