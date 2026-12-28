<?php

namespace App\Modules\Assistant\Enums;

/**
 * What an admin action does, which decides the MCP tool that runs it.
 */
enum ActionKind: string
{
    case Read = 'read';

    case Change = 'change';

    /**
     * Affects access, money, secrets or what customers receive, or cannot
     * simply be undone. Claude asks the person first.
     */
    case Sensitive = 'sensitive';

    case Upload = 'upload';

    /**
     * The name of the tool that runs actions of this kind.
     */
    public function tool(): string
    {
        return match ($this) {
            self::Read => 'read-admin',
            self::Change => 'change-admin',
            self::Sensitive => 'run-sensitive-admin-action',
            self::Upload => 'upload-to-admin',
        };
    }
}
