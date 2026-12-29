import type { ComponentProps } from 'react';
import { RecordPicker } from '@/components/record-picker';

/** Finds one of the companies the user can see. */
export function CompanyPicker(
    props: Omit<
        ComponentProps<typeof RecordPicker>,
        'types' | 'noun' | 'placeholder'
    >,
) {
    return (
        <RecordPicker
            {...props}
            types={['contacts.company']}
            noun="company"
            placeholder="Name or business number"
        />
    );
}
