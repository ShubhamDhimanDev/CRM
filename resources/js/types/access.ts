/**
 * Props of the users, teams, roles and audit log admin pages (TASK-0023,
 * TASK-0024, TASK-0026). Built on the server by their controllers. The `can` flags only decide what
 * the pages offer; the server checks every change again.
 */

export type TeamSummary = {
    id: number;
    name: string;
    /** The admin-defined label, such as "branch" or "region". */
    type: string;
    parentId: number | null;
    isArchived: boolean;
    /** Active direct members. */
    memberCount: number;
};

export type RoleLabel = { name: string; label: string };

/** A role the signed-in user may assign. */
export type AssignableRole = RoleLabel & {
    /** It manages users, roles or teams, so only an Owner hands it out. */
    privileged: boolean;
};

export type UserSummary = {
    id: number;
    name: string;
    email: string;
    roles: RoleLabel[];
    teams: { id: number; isManager: boolean }[];
    primaryTeamId: number | null;
    isActive: boolean;
    isSelf: boolean;
    can: { updateRoles: boolean; updateTeams: boolean; updateStatus: boolean };
    /** Why some changes are not offered. */
    blockedReason: string | null;
};

export type OpenInvitation = {
    id: number;
    email: string;
    name: string | null;
    roles: RoleLabel[];
    teamIds: number[];
    inviterName: string;
    /** ISO 8601. */
    expiresAt: string;
    isExpired: boolean;
    canResend: boolean;
    canRevoke: boolean;
};

/** One page of a list (Laravel's length-aware paginator as JSON). */
export type Paginated<TItem> = {
    data: TItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type UserFilters = {
    search: string;
    status: 'active' | 'deactivated' | null;
    team: number | null;
};

export type UsersPageProps = {
    users: Paginated<UserSummary>;
    filters: UserFilters;
    /** Null when the user may not invite. */
    invitations: Paginated<OpenInvitation> | null;
    roles: AssignableRole[];
    teams: TeamSummary[];
    /** Active teams the user may invite or add people into. */
    joinableTeamIds: number[];
    can: { invite: boolean; addToAnyTeam: boolean; update: boolean };
};

/** A team on the teams page, with its active members by name. */
export type TeamWithMembers = TeamSummary & {
    members: { id: number; name: string; isManager: boolean }[];
};

export type TeamsPageProps = {
    teams: TeamWithMembers[];
    /** Teams the user may move; every team for an Owner. */
    movableTeamIds: number[];
    maxDepth: number;
    can: { update: boolean; viewUsers: boolean };
};

/** How many records a scoped permission reaches. */
export type VisibilityScope = 'own' | 'team' | 'all';

/** On or off, or for a scoped permission its scope; null means none. */
export type PermissionGrant = boolean | VisibilityScope | null;

/** A column of the permission matrix. */
export type RoleSummary = RoleLabel & {
    id: number;
    description: string | null;
    isSystem: boolean;
    /** It manages users, roles or teams, so only an Owner changes it. */
    privileged: boolean;
    /** Its users must set up two-factor login before they can go on. */
    requiresTwoFactor: boolean;
    userCount: number;
    /** Keyed by permission name. */
    grants: Record<string, PermissionGrant>;
    can: {
        update: boolean;
        updatePermissions: boolean;
        delete: boolean;
        /** Only an Owner. */
        setTwoFactor: boolean;
    };
    /** Why the role cannot be changed by this user. */
    blockedReason: string | null;
};

/** A row of the permission matrix. */
export type PermissionRow = {
    name: string;
    label: string;
    description: string;
    managesAccess: boolean;
    /** The scopes to choose from; null for a permission without scopes. */
    scopes: VisibilityScope[] | null;
    isChangeable: boolean;
};

export type PermissionModule = {
    module: string;
    label: string;
    resources: { label: string; permissions: PermissionRow[] }[];
};

export type RolesPageProps = {
    roles: RoleSummary[];
    permissionModules: PermissionModule[];
    can: { update: boolean };
};

/** One page of a long list (Laravel's cursor paginator as JSON). */
export type CursorPaginated<TItem> = {
    data: TItem[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type AuditEntry = {
    id: number;
    /** ISO 8601. */
    occurredAt: string;
    event: string;
    actorType: 'user' | 'system' | 'customer' | 'integration';
    actorLabel: string | null;
    subject: {
        type: string;
        typeLabel: string;
        id: number | null;
        label: string | null;
    } | null;
    before: Record<string, unknown>;
    after: Record<string, unknown>;
    context: Record<string, unknown>;
    source: 'web' | 'queue' | 'console' | 'webhook';
    ipAddress: string | null;
};

export type AuditFilters = {
    user: number | null;
    /** A morph alias, such as `platform.user`. */
    type: string | null;
    /** With `type`: the history of one record. */
    record: number | null;
    event: string | null;
    /** `YYYY-MM-DD` in the install's time zone, as is `until`. */
    from: string | null;
    until: string | null;
};

export type AuditFilterOptions = {
    users: { id: number; name: string }[];
    types: { value: string; label: string }[];
    events: { value: string; label: string }[];
};

export type AuditLogPageProps = {
    entries: CursorPaginated<AuditEntry>;
    filters: AuditFilters;
    options: AuditFilterOptions;
    timezone: string;
    locale: string;
};

/** One backup on the server (TASK-0200); null where its details are lost. */
export type BackupRow = {
    name: string;
    createdAt: string;
    size: number;
    reason: string | null;
    version: string | null;
    isEncrypted: boolean | null;
    isCopiedOffServer: boolean;
};

export type BackupStatus = {
    isSupported: boolean;
    isRequested: boolean;
    isLate: boolean;
    lastFailure: { at: string; message: string } | null;
    dailyTime: string | null;
    hasPassword: boolean;
    leavesServer: boolean;
    canLeaveServer: boolean;
    isPlaceFixed: boolean;
};

export type BackupsPageProps = {
    backups: BackupRow[];
    status: BackupStatus;
    timezone: string;
    locale: string;
};
