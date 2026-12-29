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

export type PostalAddress = {
    addressLine1: string | null;
    addressLine2: string | null;
    locality: string | null;
    region: string | null;
    postcode: string | null;
    countryCode: string | null;
};

export type ContactDetails = PostalAddress & {
    id: number;
    firstName: string | null;
    lastName: string | null;
    displayName: string;
    email: string | null;
    phone: string | null;
    phoneE164: string | null;
    company: { id: number; name: string } | null;
    owner: { id: number; name: string } | null;
    team: { id: number; name: string } | null;
    createdAt: string | null;
    customFields: CustomFieldFormValues;
    tags: ContactTag[];
};

export type ContactsIndexPageProps = ListPageProps<ListRow> & {
    customFieldLayout: CustomFieldLayoutItem[];
    can: { create: boolean; export: boolean; chooseCompany: boolean };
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
    can: {
        update: boolean;
        delete: boolean;
        erase: boolean;
        viewCompany: boolean;
        /** Whether the form offers the companies. */
        chooseCompany: boolean;
    };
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

/** A company the customer's contacts work for (DES-0026). */
export type CompanyDetails = PostalAddress & {
    id: number;
    name: string;
    businessNumber: string | null;
    email: string | null;
    phone: string | null;
    owner: { id: number; name: string } | null;
    team: { id: number; name: string } | null;
    terms: CompanyTerms;
    createdAt: string | null;
    customFields: CustomFieldFormValues;
    tags: ContactTag[];
};

export type CompanyTerms = {
    /** Null for the payment terms of the settings. */
    paymentDueDays: number | null;
    /** Those of the settings. */
    defaultDueDays: number;
    /** Null for no limit. */
    creditLimit: string | null;
    isOnHold: boolean;
    holdReason: string | null;
};

export type CompanyContact = {
    id: number;
    displayName: string;
    email: string | null;
    phone: string | null;
    canUpdate: boolean;
};

/** Something a company owns, such as a vehicle. */
export type CompanyAsset = {
    id: number;
    /** What it is known by, such as a registration number. */
    identifier: string;
    name: string | null;
    notes: string | null;
    /** Out of use. */
    isArchived: boolean;
    customFields: CustomFieldFormValues;
};

/** What the things companies own are called here. */
export type CompanyAssetLabels = {
    singular: string;
    plural: string;
    identifier: string;
};

export type CompaniesIndexPageProps = ListPageProps<ListRow> & {
    customFieldLayout: CustomFieldLayoutItem[];
    can: { create: boolean };
};

export type CompanyShowPageProps = {
    company: CompanyDetails;
    /** Only the contacts the user can see; at most 50 are listed. */
    contacts: { rows: CompanyContact[]; total: number };
    /** Those in use first. */
    assets: CompanyAsset[];
    assetLabels: CompanyAssetLabels;
    panels: RecordPanel[];
    customFieldLayout: CustomFieldLayoutItem[];
    assetFieldLayout: CustomFieldLayoutItem[];
    can: { update: boolean; delete: boolean; setTerms: boolean };
};
