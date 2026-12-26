import type {
    CustomFieldFormValues,
    CustomFieldLayoutItem,
} from './custom-fields';
import type { ListPageProps, ListRow } from './lists';

/** A panel another module adds to a record page (contact or deal). */
export type RecordPanel = {
    key: string;
    label: string;
    /** The frontend component, such as `pipelines/contact-deals`. */
    component: string;
    props: Record<string, unknown>;
};

export type ContactTag = { id: number; name: string; colour: string | null };

export type ContactDetails = {
    id: number;
    firstName: string | null;
    lastName: string | null;
    displayName: string;
    email: string | null;
    phone: string | null;
    phoneE164: string | null;
    addressLine1: string | null;
    addressLine2: string | null;
    locality: string | null;
    region: string | null;
    postcode: string | null;
    countryCode: string | null;
    owner: { id: number; name: string } | null;
    team: { id: number; name: string } | null;
    createdAt: string | null;
    customFields: CustomFieldFormValues;
    tags: ContactTag[];
};

export type ContactsIndexPageProps = ListPageProps<ListRow> & {
    customFieldLayout: CustomFieldLayoutItem[];
    can: { create: boolean; export: boolean };
    /** The key of the importer the user may use, if any. */
    importer: string | null;
};

/** Another contact with the same email or phone number. */
export type ContactDuplicate = {
    id: number;
    displayName: string;
    email: string | null;
    phone: string | null;
    owner: string | null;
    matches: ('email' | 'phone')[];
    /** The user may merge the two. */
    canMerge: boolean;
};

/** One of the two contacts on the merge page. */
export type ContactMergeSide = ContactDetails & {
    customFieldLayout: CustomFieldLayoutItem[];
    /** What the other contact gets when this one is merged into it. */
    moves: { label: string; count: number }[];
};

export type ContactMergePageProps = {
    contacts: [ContactMergeSide, ContactMergeSide];
};

export type ContactShowPageProps = {
    contact: ContactDetails;
    duplicates: ContactDuplicate[];
    panels: RecordPanel[];
    customFieldLayout: CustomFieldLayoutItem[];
    can: { update: boolean; delete: boolean; erase: boolean };
};

/** A record named when a contact is erased. */
export type ErasureRecord = {
    label: string;
    /** Which one, and where; only for records the user may open. */
    name: string | null;
    url: string | null;
};

export type ContactErasePageProps = {
    contact: { id: number; displayName: string };
    /** What has to be finished before the contact can be erased. */
    refusals: ErasureRecord[];
    erased: { label: string; count: number }[];
    kept: ErasureRecord[];
    /** Contacts that may be the same person. */
    duplicates: { id: number; displayName: string }[];
};

export type ContactErasedPageProps = {
    contact: { id: number; displayName: string; erasedAt: string };
    kept: ErasureRecord[];
};
