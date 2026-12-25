import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/NumberingController';
import { SettingsPageHeader } from '@/components/admin/settings-page-header';
import { EmptyState } from '@/components/empty-state';
import { NumberSequenceForm } from '@/components/platform/admin/number-sequence-form';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type {
    ListOption,
    NumberSequenceRow,
    SettingsSectionInfo,
} from '@/types';

type Props = {
    section: SettingsSectionInfo;
    sequences: NumberSequenceRow[];
    resetPeriods: ListOption[];
};

const CODES = [
    { code: '{SEQ}', meaning: 'the number, for example 42' },
    { code: '{SEQ:5}', meaning: 'the number with 5 digits, 00042' },
    { code: '{YYYY}', meaning: 'the year, for example 2026' },
    { code: '{YY}', meaning: 'the year with two digits, 26' },
    { code: '{MM}', meaning: 'the month, for example 07' },
];

/** The numbers of quotes, invoices and other documents (DES-0002 P6). */
export default function Numbering({ section, sequences, resetPeriods }: Props) {
    useAdminBreadcrumbs(section.label, index());

    return (
        <>
            <SettingsPageHeader section={section} />

            {sequences.length === 0 ? (
                <EmptyState
                    title="Nothing to number"
                    description="Switch on Quotes or Billing to set up their numbers."
                />
            ) : (
                <div className="space-y-6">
                    <div className="space-y-3 text-sm">
                        <p>
                            Changes apply to new documents only. Numbers can go
                            up but never back, so that no two documents get the
                            same one.
                        </p>
                        <p>
                            A pattern is text with codes. It may hold letters,
                            digits and - / . _
                        </p>
                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                            {CODES.map(({ code, meaning }) => (
                                <div key={code} className="contents">
                                    <dt className="font-mono">{code}</dt>
                                    <dd className="text-muted-foreground">
                                        {meaning}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>

                    {sequences.map((sequence) => (
                        <NumberSequenceForm
                            key={sequence.key}
                            sequence={sequence}
                            resetPeriods={resetPeriods}
                        />
                    ))}
                </div>
            )}
        </>
    );
}
