<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportOption;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Imports\ImportRowResult;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Queries\ImportCustomFields;
use App\Modules\Reporting\Data\AdSpendData;
use App\Modules\Reporting\Models\AdSpend;
use App\Modules\Reporting\ReportingModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Imports ad spend from a CSV file, such as the report of an ad platform
 * (DES-0024 "Ad spend", #62). The columns of the Google Ads and Meta reports
 * are known by their names. Those files name no channel, so one is chosen
 * for the whole file.
 *
 * A row for a campaign and days that are there already replaces the amount,
 * so importing a file twice counts nothing twice.
 */
class AdSpendImporter implements Importer
{
    private const string FIRST_DAY = 'spend.first_day';

    private const string LAST_DAY = 'spend.last_day';

    private const string CHANNEL = 'spend.channel';

    private const string CAMPAIGN = 'spend.campaign';

    private const string AMOUNT = 'spend.amount';

    private const string CURRENCY = 'spend.currency';

    private const string NOTE = 'spend.note';

    public function __construct(
        private readonly SaveAdSpend $saveAdSpend,
        private readonly ImportCustomFields $texts,
        private readonly Settings $settings,
    ) {}

    public function key(): string
    {
        return 'reporting.ad_spend';
    }

    public function label(): string
    {
        return __('Ad spend');
    }

    public function module(): string
    {
        return ReportingModule::key();
    }

    public function permission(): string
    {
        return AdSpend::UPDATE_PERMISSION;
    }

    public function recordType(): string
    {
        return AdSpend::ALIAS;
    }

    public function fields(User $user): array
    {
        $group = __('Ad spend');
        $currency = mb_strtolower((string) $this->settings->get(RegionalSettings::class)->currency);

        return [
            new ImportField(self::FIRST_DAY, __('First day'), $group, ['day', 'date', 'start', 'start date', 'from', 'reporting starts'], isRequired: true),
            new ImportField(self::LAST_DAY, __('Last day'), $group, ['end', 'end date', 'to', 'until', 'reporting ends']),
            new ImportField(self::CHANNEL, __('Channel'), $group),
            new ImportField(self::CAMPAIGN, __('Campaign'), $group, ['campaign name']),
            new ImportField(self::AMOUNT, __('Amount'), $group, ['cost', 'spend', 'ad spend', 'amount spent', "amount spent ({$currency})", "cost ({$currency})", 'total cost'], isRequired: true),
            new ImportField(self::CURRENCY, __('Currency'), $group, ['currency code', 'account currency']),
            new ImportField(self::NOTE, __('Note'), $group, ['notes', 'comment']),
        ];
    }

    public function identifyingFields(): array
    {
        return [self::FIRST_DAY];
    }

    public function options(): array
    {
        $channels = $this->channels();

        return [
            new ImportOption(
                key: 'channel',
                label: __('Channel'),
                choices: $channels->options(),
                default: $channels->options()[0]['value'] ?? null,
                help: __('For rows that do not name one, such as those of Google Ads (paid search) and Meta (paid social).'),
            ),
            new ImportOption(
                key: 'update_existing',
                label: __('Replace amounts that are already entered'),
                default: true,
                help: __('For a row with the same channel, campaign and days. When off, such rows are rejected.'),
            ),
        ];
    }

    public function import(ImportRow $row): ImportRowResult
    {
        return DB::transaction(function () use ($row): ImportRowResult {
            $firstDay = $this->day($row, self::FIRST_DAY) ?? throw ValidationException::withMessages(['first_day' => __('The row has no day.')]);
            $lastDay = $this->day($row, self::LAST_DAY) ?? $firstDay;
            $channel = $this->channel($row);
            $campaign = $row->text(self::CAMPAIGN);
            $this->guardCurrency($row);

            $found = AdSpend::query()
                ->where('channel', $channel)
                ->where('campaign_key', AdSpend::campaignKey($campaign))
                ->where('first_day', $firstDay)
                ->where('last_day', $lastDay)
                ->lockForUpdate()
                ->first();

            if ($found !== null) {
                $this->guardReplacing($row, $found);
            }

            $saved = $this->saveAdSpend->handle($row->user, new AdSpendData(
                firstDay: $firstDay,
                lastDay: $lastDay,
                channel: $channel,
                campaign: $found === null ? $campaign : $found->campaign,
                amount: ImportCustomFields::number($row->text(self::AMOUNT) ?? ''),
                note: $row->text(self::NOTE) ?? $found?->note,
            ), $found);

            // Not a change of the spend, so it is not audited.
            AdSpend::query()->whereKey($saved->id)->toBase()->update(['import_key' => $row->key]);

            return match (true) {
                $found === null => ImportRowResult::created(),
                $saved->wasChanged() => ImportRowResult::updated(),
                default => ImportRowResult::updated(__('Nothing to change: this amount was already entered.')),
            };
        });
    }

    /**
     * A report split further, such as by ad set, has several rows for a
     * campaign and day. The last one is not the total, so it must not
     * replace the others.
     *
     * @throws ValidationException
     */
    private function guardReplacing(ImportRow $row, AdSpend $found): void
    {
        $isSameRow = $found->import_key === $row->key;

        if (! $isSameRow && $found->import_key !== null && Str::beforeLast($found->import_key, ':') === Str::beforeLast($row->key, ':')) {
            throw ValidationException::withMessages(['first_day' => __('An earlier row of this file has the same campaign and days. Only that one was counted. Export the report with one row for each campaign and day.')]);
        }

        if (! $isSameRow && ! $row->isOn('update_existing')) {
            throw ValidationException::withMessages(['first_day' => __('This spend is already entered.')]);
        }
    }

    /**
     * @throws ValidationException when the text is no date
     */
    private function day(ImportRow $row, string $field): ?string
    {
        $text = $row->text($field);

        return $text === null ? null : $this->texts->day($text)
            ?? throw ValidationException::withMessages(['first_day' => __('":text" is not a date such as 2026-12-23.', ['text' => Str::limit($text, 40)])]);
    }

    /**
     * The key of the channel the row names, by its key or its name.
     *
     * @throws ValidationException
     */
    private function channel(ImportRow $row): string
    {
        $text = $row->text(self::CHANNEL);

        if ($text === null) {
            $chosen = $row->options['channel'] ?? null;

            return is_string($chosen) ? $chosen : throw ValidationException::withMessages(['channel' => __('Choose a channel from the list.')]);
        }

        $options = $this->channels()->options();
        $match = array_find($options, fn (array $option): bool => $option['value'] === $text)
            ?? array_find($options, fn (array $option): bool => mb_strtolower($option['label']) === mb_strtolower($text));

        return $match['value'] ?? throw ValidationException::withMessages(['channel' => __('There is no channel ":channel".', ['channel' => Str::limit($text, 40)])]);
    }

    /**
     * Amounts are not converted, so one in another currency is refused.
     *
     * @throws ValidationException
     */
    private function guardCurrency(ImportRow $row): void
    {
        $text = $row->text(self::CURRENCY);
        $currency = $this->settings->get(RegionalSettings::class)->currency;

        if ($text !== null && $currency !== null && mb_strtoupper($text) !== $currency) {
            throw ValidationException::withMessages(['amount' => __('The amount is in :other, but the CRM works in :currency.', ['other' => Str::limit($text, 10), 'currency' => $currency])]);
        }
    }

    private function channels(): LeadChannelsSettings
    {
        return $this->settings->get(LeadChannelsSettings::class);
    }
}
