import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { NamedKeyList } from '@/components/admin/named-key-list';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { namedKeyEntries, namedKeyRows } from '@/lib/named-keys';
import type {
    LeadChannel,
    LeadChannelsSettingsValues,
    SettingsSectionPageProps,
} from '@/types';

const GROUPS: { value: LeadChannel['group']; label: string }[] = [
    { value: 'paid', label: 'Paid' },
    { value: 'organic', label: 'Organic' },
    { value: 'direct', label: 'Direct' },
    { value: 'referral', label: 'Referral' },
    { value: 'other', label: 'Other' },
];

type Props = SettingsSectionPageProps<LeadChannelsSettingsValues> & {
    /** The key of the channel that has to stay. */
    fixedChannel: string;
};

/** The channels of leads (DES-0007 K10, `leads.channels`). */
export default function LeadChannelsSettings({
    section,
    values,
    fixedChannel,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({ channels: namedKeyRows(values.channels) });
    const fixed = form.data.channels.find(({ key }) => key === fixedChannel);

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform(({ channels }) => ({
            channels: namedKeyEntries(channels, 'channel'),
        }));
        form.submit(update(params), {
            preserveScroll: true,
            // Shows the new channels with the keys they got.
            preserveState: 'errors',
        });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-6">
                <p className="text-sm text-muted-foreground">
                    Leads keep their channel when it is renamed or removed.
                    {fixed &&
                        ` "${fixed.label}" has to stay, because leads that no rule matches get it.`}
                </p>
                <NamedKeyList
                    field="channels"
                    noun="channel"
                    rows={form.data.channels}
                    errors={form.errors}
                    max={50}
                    labelMax={50}
                    onChange={(channels) => form.setData('channels', channels)}
                    newRow={(id) => ({
                        id,
                        key: null,
                        label: '',
                        group: 'other' as const,
                    })}
                    canRemove={({ key }) => key !== fixedChannel}
                >
                    {(row, change) => (
                        <Select
                            value={row.group}
                            onValueChange={(group) =>
                                change({ group: group as LeadChannel['group'] })
                            }
                        >
                            <SelectTrigger
                                aria-label={`Kind of ${row.label || 'channel'}`}
                                className="w-32"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {GROUPS.map(({ value, label }) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </NamedKeyList>

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
