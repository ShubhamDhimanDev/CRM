<?php

namespace App\Modules\Leads\Actions;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What the service-area Actions share (DES-0007 "Leads", #6): the name
 * check and how postcodes and localities are written and compared
 * (ADR-0007).
 */
class ServiceAreaRules
{
    public const int NAME_MAX = 100;

    public const int POSTCODE_MAX = 20;

    public const int LOCALITY_MAX = 100;

    /** How many postcodes, or localities, one area may cover. */
    public const int LOCATIONS_MAX = 10000;

    public static function normalizePostcode(string $postcode): string
    {
        return mb_strtoupper(trim($postcode));
    }

    public static function normalizeLocality(string $locality): string
    {
        return mb_strtolower((string) Str::of($locality)->squish());
    }

    /**
     * @throws ValidationException keyed `name`
     */
    public function name(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        return $name;
    }

    /**
     * Every postcode the entries cover, once and in order. An entry is a
     * postcode or a range of numbers of the same length, such as
     * "2000-2234".
     *
     * @param  list<string>  $entries
     * @return list<string>
     *
     * @throws ValidationException keyed `postcodes`
     */
    public function postcodes(array $entries): array
    {
        $postcodes = [];

        foreach ($entries as $entry) {
            $entry = self::normalizePostcode($entry);

            if ($entry === '') {
                continue;
            }

            if (preg_match('/^(\d{1,9})\s*[-\x{2013}]\s*(\d{1,9})$/Du', $entry, $range) === 1) {
                $width = strlen($range[1]);
                $first = (int) $range[1];
                $last = (int) $range[2];

                if ($width !== strlen($range[2]) || $first > $last) {
                    throw ValidationException::withMessages(['postcodes' => __('The range :range must go from a lower to a higher postcode of the same length, such as 2000-2234.', ['range' => $entry])]);
                }

                $this->ensureFits('postcodes', count($postcodes) + $last - $first + 1);

                for ($postcode = $first; $postcode <= $last; $postcode++) {
                    $postcodes[] = str_pad((string) $postcode, $width, '0', STR_PAD_LEFT);
                }

                continue;
            }

            if (mb_strlen($entry) > self::POSTCODE_MAX) {
                throw ValidationException::withMessages(['postcodes' => __('The postcode :postcode is longer than :max characters.', ['postcode' => Str::limit($entry, 30), 'max' => self::POSTCODE_MAX])]);
            }

            $postcodes[] = $entry;
            $this->ensureFits('postcodes', count($postcodes));
        }

        return $this->sorted($postcodes);
    }

    /**
     * @param  list<string>  $entries
     * @return list<string>
     *
     * @throws ValidationException keyed `localities`
     */
    public function localities(array $entries): array
    {
        $localities = array_values(array_filter(array_map(self::normalizeLocality(...), $entries), fn (string $locality): bool => $locality !== ''));
        $this->ensureFits('localities', count($localities));

        foreach ($localities as $locality) {
            if (mb_strlen($locality) > self::LOCALITY_MAX) {
                throw ValidationException::withMessages(['localities' => __('The locality :locality is longer than :max characters.', ['locality' => Str::limit($locality, 30), 'max' => self::LOCALITY_MAX])]);
            }
        }

        return $this->sorted($localities);
    }

    /**
     * Postcodes with runs of numbers written as ranges again, for people to
     * read and edit.
     *
     * @param  list<string>  $postcodes
     * @return list<string>
     */
    public static function asRanges(array $postcodes): array
    {
        sort($postcodes, SORT_STRING);
        $entries = [];
        $first = $last = null;

        foreach ([...$postcodes, null] as $postcode) {
            $isNext = $postcode !== null && $last !== null
                && ctype_digit($postcode) && ctype_digit($last)
                && strlen($postcode) === strlen($last) && strlen($postcode) <= 9
                && (int) $postcode === (int) $last + 1;

            if (! $isNext) {
                if ($first !== null) {
                    $entries[] = $first === $last ? $first : $first.'-'.$last;
                }

                $first = $postcode;
            }

            $last = $postcode;
        }

        return $entries;
    }

    /**
     * @throws ValidationException
     */
    private function ensureFits(string $field, int $count): void
    {
        if ($count > self::LOCATIONS_MAX) {
            throw ValidationException::withMessages([$field => __('A service area can cover at most :max entries. Split it into more areas.', ['max' => self::LOCATIONS_MAX])]);
        }
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values, SORT_STRING);

        return $values;
    }
}
