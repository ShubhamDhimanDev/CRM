import type { ComponentProps } from 'react';
import { RecordPicker } from '@/components/record-picker';

/** Finds one of the contacts the user can see by name, email or phone. */
export function ContactPicker(
    props: Omit<
        ComponentProps<typeof RecordPicker>,
        'types' | 'noun' | 'placeholder'
    >,
) {
    return (
        <RecordPicker
            {...props}
            types={['contacts.contact']}
            noun="contact"
            placeholder="Name, email or phone number"
        />
    );
}
