/**
 * Integrations admin page props (DES-0004, TASK-0031). Built on the server
 * by `ConnectionController`; secrets never reach the browser, only whether
 * each secret field is set.
 */

export type ConnectionStatus =
    | 'pending'
    | 'active'
    | 'error'
    | 'revoked'
    | 'disconnected';

export type ProviderAuthType = 'oauth' | 'api_key' | 'none';

/** One value an administrator enters to connect a provider. */
export type ProviderField = {
    key: string;
    label: string;
    /** Stored encrypted under `credentials.<key>`; never shown again. */
    secret: boolean;
    required: boolean;
    help: string | null;
};

/** A field of the client's own developer app at a provider. */
export type ProviderAppField = ProviderField & {
    /** Null for a secret, which is never shown again. */
    value: string | null;
    isSet: boolean;
};

export type ProviderSetupPageProps = {
    provider: {
        key: string;
        label: string;
        description: string;
        /** What one account is called there: a page, an organisation. */
        accountNoun: string;
    };
    /** What to do in the client's own app, in order. */
    steps: string[];
    fields: ProviderAppField[];
    /** To enter in that app; the sign-in returns here. */
    redirectUri: string;
    /** To enter in that app; null when the provider sends no webhooks. */
    webhookUrl: string | null;
    /** Every required detail is saved. */
    canConnect: boolean;
    /** How many users connected their own account; null for one shared connection. */
    connectedUsers: number | null;
    connection: {
        label: string;
        status: ConnectionStatus;
        statusLabel: string;
    } | null;
};

/** Something the person who signed in can connect, such as a Facebook page. */
export type ProviderAccount = { id: string; name: string };

export type ProviderAccountsPageProps = {
    provider: { key: string; label: string; accountNoun: string };
    accounts: ProviderAccount[];
    /** The account that is connected now. */
    connectedId: string | null;
};

/** An installed provider the install can connect to. */
export type IntegrationProvider = {
    key: string;
    label: string;
    description: string;
    authType: ProviderAuthType;
    perUser: boolean;
    /** Connected with the connect form (API keys or settings, install-wide). */
    connectsWithForm: boolean;
    /** It already has an open install-wide connection. */
    isConnected: boolean;
    /** What to do at the provider before connecting, in order. */
    setupSteps: string[];
    /** Where the provider sends its events; null when it sends none. */
    webhookUrl: string | null;
    fields: ProviderField[];
};

export type ConnectionSetting = {
    key: string;
    label: string;
    value: string | null;
};

export type ConnectionSecretState = {
    key: string;
    label: string;
    isSet: boolean;
};

export type IntegrationConnection = {
    id: number;
    provider: string;
    providerLabel: string;
    /** False when the provider's code is no longer installed. */
    isInstalled: boolean;
    label: string;
    status: ConnectionStatus;
    statusLabel: string;
    /** The user of a per-user connection (a mailbox); null when install-wide. */
    owner: { id: number; name: string } | null;
    externalAccountId: string | null;
    settings: ConnectionSetting[];
    credentials: ConnectionSecretState[];
    /** The stored keys can no longer be read; the required ones must be entered again. */
    needsCredentials: boolean;
    /** The provider has a health check and the connection can be checked. */
    canCheck: boolean;
    /** ISO 8601; the later of the last success and the last error. */
    lastCheckedAt: string | null;
    /** The sanitised reason of the last failure; null while connected or being checked. */
    lastError: string | null;
    connectedAt: string | null;
};

/** One page of connections (Laravel's length-aware paginator as JSON). */
export type PaginatedConnections = {
    data: IntegrationConnection[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type ConnectionsPageProps = {
    connections: PaginatedConnections;
    providers: IntegrationProvider[];
    can: { manage: boolean };
};
