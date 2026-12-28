/**
 * Platform shared props (DES-0002 "Branding delivery to the frontend",
 * TASK-0018, TASK-0021). Built on the server by `NavigationRegistry`.
 */

/** One menu link; `href` is a relative URL built from a route name. */
export type NavigationLink = {
    key: string;
    label: string;
    href: string;
    /** Lucide icon name from `@/lib/icons`; unknown names fall back. */
    icon: string;
};

export type NavigationGroup = {
    label: string | null;
    items: NavigationLink[];
};

/** The shared `navigation` prop on every signed-in page. */
export type Navigation = {
    main: NavigationGroup[];
    user: NavigationLink[];
    hasAdmin: boolean;
};

/** One link of the admin side menu (`adminNavigation`, admin pages only). */
export type AdminNavigationLink = {
    key: string;
    label: string;
    href: string;
    /** The page asks for the password again, so it is never prefetched. */
    confirmsPassword: boolean;
};

export type AdminNavigationGroup = {
    key: string;
    label: string;
    items: AdminNavigationLink[];
};

/** The `section` prop every admin settings page receives. */
export type SettingsSectionInfo = {
    key: string;
    label: string;
    description: string | null;
    /** Route parameter `module` of `admin.settings.*`. */
    module: string;
    /** Route parameter `section` of `admin.settings.*`. */
    slug: string;
    confirmsPassword: boolean;
};

/** Props shared by every admin settings page. */
export type SettingsSectionPageProps<TValues> = {
    section: SettingsSectionInfo;
    values: TValues;
};

export type BrandSettingsValues = {
    display_name: string | null;
    logo_path: string | null;
    logo_dark_path: string | null;
    icon_path: string | null;
    favicon_path: string | null;
    pwa_icon_paths: Record<string, string>;
    primary_colour: string;
    primary_colour_dark: string | null;
    accent_colour: string;
};

export type BusinessIdentifier = {
    label: string;
    value: string;
    show_on_documents: boolean;
};

export type BusinessSettingsValues = {
    legal_name: string | null;
    trading_name: string | null;
    address: {
        lines: string[];
        locality: string | null;
        region: string | null;
        postcode: string | null;
        country: string | null;
    };
    phone: string | null;
    email: string | null;
    website: string | null;
    identifiers: BusinessIdentifier[];
};

export type RegionalSettingsValues = {
    locale: string;
    timezone: string;
    currency: string | null;
    date_format: string;
    time_format: string;
    week_starts_on: number;
    business_days: number[];
};

export type RegionalOptions = {
    locales: string[];
    timezones: string[];
    currencies: string[];
    dateFormats: string[];
    timeFormats: string[];
};

export type EmailSettingsValues = {
    from_name: string | null;
    reply_to: string | null;
    footer_text: string | null;
};

export type TaxRate = {
    key: string;
    name: string;
    /** Four-decimal string, never a float (DES-0009 M4). */
    percent: string;
    archived: boolean;
};

export type TaxSettingsValues = {
    prices_include_tax: boolean;
    rounding: string;
    tax_label: string;
    rates: TaxRate[];
    default_rate_key: string;
};

export type BankDetail = {
    label: string;
    value: string;
};

export type PaymentTermsSettingsValues = {
    due_days: number;
    terms_text: string | null;
    bank_details: BankDetail[];
    document_title: string;
    credit_note_title: string;
    invoice_footer: string | null;
};

export type ModuleDependencyKind = 'hard' | 'guarded' | 'event';

/** One row of the admin modules page. */
export type ModuleSummary = {
    key: string;
    label: string;
    description: string;
    icon: string;
    isCore: boolean;
    enabled: boolean;
    dependencies: {
        key: string;
        label: string;
        kind: ModuleDependencyKind;
    }[];
    /** Why the switch cannot be flipped now; null when it can. */
    blockedReason: string | null;
};

/** Brand colours as upper-case `#RRGGBB` (TASK-0022). */
export type BrandColours = {
    primary: string;
    /** Null while dark mode uses the primary colour. */
    primaryDark: string | null;
    accent: string;
};

/**
 * The shared `brand` prop on every page, guests included (DES-0002,
 * TASK-0022). Image URLs are null until uploaded; the UI then shows a
 * neutral mark built from the name.
 */
export type Brand = {
    name: string;
    logoUrl: string | null;
    logoDarkUrl: string | null;
    /** The square icon (192 px when generated). */
    iconUrl: string | null;
    faviconUrl: string | null;
    appleTouchIconUrl: string | null;
    colours: BrandColours;
    /** Theme token overrides for `<style id="brand-tokens">`. */
    themeCss: string;
};

/**
 * The shared `currency` prop on signed-in pages (DES-0009): the install's one
 * currency and the locale its amounts are written in.
 */
export type InstallCurrency = {
    code: string;
    minorUnits: number;
    locale: string;
};

/** A brand image an admin uploads (`BrandImage` enum on the server). */
export type BrandImageKind = 'logo' | 'logo_dark' | 'icon';

export type DocumentSettingsValues = {
    /** Null for the usual size of the region. */
    paper_size: string | null;
    footer_text: string | null;
};

/** One kind of document number on the numbering page. */
export type NumberSequenceRow = {
    /** For example `billing.invoice`. */
    key: string;
    label: string;
    pattern: string;
    resetPeriod: string;
    nextNumber: number;
    /** The year and month the next number is written with. */
    year: string;
    month: string;
};
