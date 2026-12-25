<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\SequencePattern;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Takes the next number of a sequence, without gaps (DES-0009 T5,
 * "Numbering").
 *
 * Call it inside the transaction that stores the document, as the last lock
 * before the document is written: the sequence row stays locked until that
 * transaction ends, and a rollback gives the number back. Run the
 * transaction with `attempts: 3`, and do no mail, PDF or HTTP work in it.
 *
 * The number is dated by the moment it is taken, so a document cannot get a
 * number in a period that is over.
 */
class NextNumber
{
    public function __construct(
        private readonly NumberSequenceRegistry $sequences,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  string  $key  A registered sequence, for example `billing.invoice`
     *
     * @throws InvalidArgumentException when no module registered the key
     * @throws LogicException outside a transaction
     */
    public function handle(string $key): string
    {
        $definition = $this->sequences->get($key);

        if (DB::transactionLevel() === 0) {
            throw new LogicException("Take a number of [{$key}] inside the transaction that stores its document.");
        }

        if (NumberSequence::query()->where('key', $key)->doesntExist()) {
            // Two first documents at once: the second insert is ignored, and both lock the same row below.
            NumberSequence::query()->insertOrIgnore([
                'key' => $key,
                'pattern' => $definition->pattern,
                'next_number' => 1,
                'reset_period' => $definition->resetPeriod->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $sequence = NumberSequence::query()->where('key', $key)->lockForUpdate()->sole();
        $now = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone);

        $sequence->enterPeriodOf($now);
        $number = SequencePattern::of($sequence->pattern)->render($sequence->next_number, $sequence->dateInPeriod($now));

        // The counter moves with every document; only changes by an admin are audited.
        $sequence->next_number++;
        $sequence->saveQuietly();

        return $number;
    }
}
