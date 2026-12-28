<?php

namespace App\Modules\Leads\Console\Commands;

use App\Modules\Leads\Actions\TakeInUnfinishedForms;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Makes leads of forms that visitors left unfinished (DES-0021), on a
 * schedule.
 */
#[Signature('leads:unfinished')]
#[Description('Make leads of website forms that visitors left unfinished')]
class TakeInUnfinishedFormsCommand extends Command
{
    public function handle(TakeInUnfinishedForms $takeInUnfinishedForms): int
    {
        $this->components->info("{$takeInUnfinishedForms->handle()} unfinished forms taken in.");

        return self::SUCCESS;
    }
}
