<?php

namespace App\Modules\Platform\Console\Commands;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Lets a user back in who lost both their phone and their recovery codes
 * (TASK-0141). They sign in with their password and set two-factor login up
 * again when a role of theirs requires it. Only somebody with access to the
 * server can run it, after checking who is asking.
 */
#[Signature('crm:two-factor:reset {email : The email address of the user}')]
#[Description('Turn off two-factor login of a user who lost their phone and recovery codes')]
class ResetTwoFactorCommand extends Command
{
    public function handle(DisableTwoFactorAuthentication $disable, RecordAudit $recordAudit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error('No user has this email address.');

            return self::FAILURE;
        }

        if ($user->two_factor_secret === null) {
            $this->components->info('This user has no two-factor login. Nothing was changed.');

            return self::SUCCESS;
        }

        if (! $this->components->confirm("Turn off two-factor login of {$user->name} <{$user->email}>?", ! $this->input->isInteractive())) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $disable, $recordAudit): void {
            $disable($user);

            $recordAudit->handle(new AuditEntry(
                event: 'platform.user.two_factor_reset',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
            ));
        });

        $this->components->info('Two-factor login is off. The user can sign in with their password now.');

        return self::SUCCESS;
    }
}
