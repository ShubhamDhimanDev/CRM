import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    edit,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/SettingsSectionController';
import { NamedKeyList } from '@/components/admin/named-key-list';
import { SettingsFormFooter } from '@/components/admin/settings-form-footer';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import InputError from '@/components/input-error';
import { ScoringRulesEditor } from '@/components/leads/admin/scoring-rules-editor';
import type { EditedScoringRule } from '@/components/leads/admin/scoring-rules-editor';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import { controlProps, fieldError } from '@/lib/form-errors';
import { namedKeyEntries, namedKeyRows } from '@/lib/named-keys';
import type {
    LeadScoringSettingsValues,
    ScoringChoices,
    SettingsSectionPageProps,
} from '@/types';

type Props = SettingsSectionPageProps<LeadScoringSettingsValues> & {
    choices: ScoringChoices;
};

/** The bands and rules of lead scores (DES-0021, `leads.scoring`). */
export default function LeadScoringSettings({
    section,
    values,
    choices,
}: Props) {
    const params = { module: section.module, section: section.slug };
    useAdminBreadcrumbs(section.label, edit(params));

    const form = useForm({
        enabled: values.enabled,
        bands: namedKeyRows(values.bands).map((band) => ({
            ...band,
            min_score: String(band.min_score),
        })),
        rules: values.rules.map((rule, index): EditedScoringRule => ({
            ...rule,
            id: index + 1,
            at_least: rule.at_least === null ? '' : String(rule.at_least),
            points: String(rule.points),
        })),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.transform(({ enabled, bands, rules }) => ({
            enabled,
            bands: namedKeyEntries(bands, 'band'),
            rules: rules.map(({ id: _id, at_least, ...rule }) => ({
                ...rule,
                at_least: at_least === '' ? null : at_least,
            })),
        }));
        form.submit(update(params), {
            preserveScroll: true,
            // Shows the bands in their new order with the keys they got.
            preserveState: 'errors',
        });
    }

    return (
        <>
            <SettingsPageHeader section={section} />

            <form onSubmit={submit} className="space-y-8">
                <div className="grid gap-2">
                    <div className="flex items-center gap-3">
                        <Switch
                            {...controlProps('enabled', form.errors.enabled)}
                            checked={form.data.enabled}
                            onCheckedChange={(checked) =>
                                form.setData('enabled', checked)
                            }
                        />
                        <Label htmlFor="enabled">Score leads</Label>
                    </div>
                    <p
                        id="enabled-description"
                        className="text-sm text-muted-foreground"
                    >
                        Every open lead gets 0 to 100 points. After a change
                        here, the open leads are scored again within a few
                        minutes, without telling the managers.
                    </p>
                    <InputError
                        id="enabled-error"
                        message={form.errors.enabled}
                    />
                </div>

                <section className="space-y-3" aria-labelledby="scoring-bands">
                    <div className="space-y-1">
                        <h3 id="scoring-bands" className="font-medium">
                            Bands
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            A lead is in the highest band whose points it
                            reaches. The managers of its team are told once per
                            lead, in the app and by email; without managers the
                            owners are.
                        </p>
                    </div>
                    <NamedKeyList
                        field="bands"
                        noun="band"
                        rows={form.data.bands}
                        errors={form.errors}
                        max={10}
                        labelMax={50}
                        onChange={(bands) => form.setData('bands', bands)}
                        newRow={(id) => ({
                            id,
                            key: null,
                            label: '',
                            min_score: '',
                            alerts_managers: false,
                        })}
                    >
                        {(row, change) => (
                            <>
                                <label className="flex items-center gap-2 text-sm">
                                    from
                                    <Input
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        max={100}
                                        aria-label={`Points from which a lead is ${row.label || 'in this band'}`}
                                        aria-invalid={
                                            fieldError(
                                                form.errors,
                                                `bands.${form.data.bands.indexOf(row)}.min_score`,
                                            )
                                                ? true
                                                : undefined
                                        }
                                        value={row.min_score}
                                        onChange={(event) =>
                                            change({
                                                min_score: event.target.value,
                                            })
                                        }
                                        className="w-20"
                                        required
                                    />
                                    points
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={row.alerts_managers}
                                        onCheckedChange={(checked) =>
                                            change({
                                                alerts_managers:
                                                    checked === true,
                                            })
                                        }
                                    />
                                    Tell the managers
                                </label>
                            </>
                        )}
                    </NamedKeyList>
                </section>

                <ScoringRulesEditor
                    rules={form.data.rules}
                    choices={choices}
                    errors={form.errors}
                    onChange={(rules) => form.setData('rules', rules)}
                />

                <SettingsFormFooter processing={form.processing} />
            </form>
        </>
    );
}
