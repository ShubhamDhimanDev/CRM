<?php

namespace App\Modules\Scheduling\Data;

use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The service reminders one message to a customer is about (DES-0028), the
 * first due first.
 */
final readonly class DueServices
{
    /**
     * Named one by one, so that a fleet does not fill the email.
     */
    private const int NAMED_MAX = 20;

    /**
     * @param  list<ServiceReminder>  $reminders
     */
    public function __construct(public array $reminders)
    {
        if ($reminders === []) {
            throw new InvalidArgumentException('There is no service to remind of.');
        }
    }

    public function first(): ServiceReminder
    {
        return $this->reminders[0];
    }

    /**
     * What is due, in one text; null when none of it has a name.
     */
    public function names(int $max = self::NAMED_MAX): ?string
    {
        $names = array_values(array_unique(array_filter(array_map(fn (ServiceReminder $reminder): ?string => $reminder->vehicleName(), $this->reminders))));

        if ($names === []) {
            return null;
        }

        $more = count($names) - $max;
        $text = implode('; ', array_map(fn (string $name): string => Str::limit($name, 120), array_slice($names, 0, $max)));

        return $more > 0 ? __(':names and :count more', ['names' => $text, 'count' => $more]) : $text;
    }
}
