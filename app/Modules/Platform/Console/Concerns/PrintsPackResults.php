<?php

namespace App\Modules\Platform\Console\Concerns;

use App\Modules\Platform\Data\PackResult;

/**
 * Output shared by `crm:install` and `crm:upgrade`.
 */
trait PrintsPackResults
{
    private function printPackResult(PackResult $result): void
    {
        $this->components->twoColumnDetail(
            "Pack {$result->packKey} {$result->version}",
            sprintf('%d created, %d kept', $result->createdCount(), $result->adoptedCount()),
        );

        if ($result->pendingSections() !== []) {
            $this->components->twoColumnDetail('  Sections waiting for their module', implode(', ', $result->pendingSections()));
        }

        $this->printWaitingItems($result->pendingItems());
    }

    /**
     * @param  list<string>  $items  As `<section>: <record key> (<reason>)`
     */
    private function printWaitingItems(array $items): void
    {
        if ($items === []) {
            return;
        }

        $this->line('  Pack items not applied yet:');
        $this->listLines($items);
    }

    /**
     * Prints each line as a bullet, unwrapped, so messages stay greppable in deploy logs.
     *
     * @param  list<string>  $lines
     */
    private function listLines(array $lines): void
    {
        foreach ($lines as $line) {
            $this->line("  - {$line}");
        }
    }
}
