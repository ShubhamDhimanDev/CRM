import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import type { SettingsSectionInfo } from '@/types';

/** The browser title and heading of an admin settings section. */
export function SettingsPageHeader({
    section,
}: {
    section: SettingsSectionInfo;
}) {
    return (
        <>
            <Head title={section.label} />
            <Heading
                variant="small"
                title={section.label}
                description={section.description ?? undefined}
            />
        </>
    );
}
