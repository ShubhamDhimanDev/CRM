<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Adapters\WhatsApp\WhatsAppChats;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Leads\Contracts\AdConversionFailed;
use App\Modules\Leads\Contracts\AdConversions;
use App\Modules\Leads\Data\AdConversion;
use App\Modules\Leads\Enums\AdConversionEvent;

/**
 * Meta's Conversions API (#10, DES-0036): tells Meta which leads from its ads
 * became customers, so that it shows the ads to people like them.
 *
 * Of the contact it sends the email address and the phone number, hashed, as
 * Meta asks; Meta recognises its own users by them. It never sends a name, an
 * address, a message or what the deal is about.
 */
class MetaConversions implements AdConversions
{
    /**
     * A connection of its own, so that reading leads or using WhatsApp never
     * means sending customer data.
     */
    public const string KEY = 'meta_conversions';

    public const string LABEL = 'Meta conversion events';

    /**
     * Meta refuses older events.
     */
    private const int MAX_AGE_DAYS = 7;

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly MetaTokenApi $api,
    ) {}

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('dataset_id', 'Dataset ID', help: 'In the Meta Events Manager under Data sources, the dataset (or pixel) of your ads.'),
            new ProviderField('access_token', 'Access token', secret: true, help: 'In the Events Manager in the settings of the dataset, under Conversions API, Generate access token.'),
            new ProviderField('whatsapp_dataset_id', 'Dataset ID of WhatsApp ads', required: false, help: 'Only when you run ads that open a WhatsApp chat: the dataset linked to your WhatsApp account. Empty for the same one.'),
            new ProviderField('test_event_code', 'Test event code', required: false, help: 'Only to try it: events then show under Test events and do not count. Empty it afterwards.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Connecting does not send anything yet. That starts when you switch on conversion events in the admin panel under Leads, Conversion events, where you also see what is sent.',
            'Open the Meta Events Manager and choose the dataset your ads use, or create one.',
            'In its settings, under Conversions API, generate an access token.',
            'Tell your customers in your privacy policy that you share this with Meta. In some countries you need their consent.',
        ];
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return self::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(self::KEY);
    }

    public function accepts(AdConversion $conversion): bool
    {
        return $this->leadId($conversion) !== null || isset($conversion->clickIds['fbclid']) || $this->isWhatsApp($conversion);
    }

    public function send(AdConversion $conversion): void
    {
        $connection = $this->connections->for(self::KEY) ?? throw new AdConversionFailed(__('Meta is not connected.'), canRetry: true);

        if ($conversion->occurredAt->addDays(self::MAX_AGE_DAYS)->isPast()) {
            throw new AdConversionFailed(__('It is older than 7 days, which Meta does not take.'));
        }

        $isWhatsApp = $this->isWhatsApp($conversion);

        if ($isWhatsApp && $conversion->event === AdConversionEvent::Purchase && ($conversion->value === null || $conversion->currency === null)) {
            throw new AdConversionFailed(__('Meta takes a sale from WhatsApp only with a value, and the deal has none.'));
        }

        $datasetId = $isWhatsApp ? $connection->setting('whatsapp_dataset_id') ?? $connection->setting('dataset_id') : $connection->setting('dataset_id');

        try {
            $this->api->post($connection, "{$datasetId}/events", array_filter([
                'data' => [$isWhatsApp ? $this->whatsAppEvent($conversion) : $this->leadEvent($conversion)],
                'test_event_code' => $connection->setting('test_event_code'),
            ]));
        } catch (IntegrationRequestFailed $exception) {
            throw new AdConversionFailed(
                match ($exception->errorCode) {
                    '190' => __('Meta does not accept the access token.'),
                    '100' => __('Meta did not take it: it may not know the dataset, or the lead.'),
                    default => $exception->getMessage(),
                },
                canRetry: $exception->isOutage() || in_array($exception->errorCode, ['190', '4', '17', '80004'], true),
                retryAfter: $exception->retryAfter,
            );
        }
    }

    /**
     * An ad with a form, or one that leads to the website.
     *
     * @return array<string, mixed>
     */
    private function leadEvent(AdConversion $conversion): array
    {
        $clickId = $conversion->clickIds['fbclid'] ?? null;

        return [
            'event_name' => match ($conversion->event) {
                AdConversionEvent::Lead => 'Lead',
                AdConversionEvent::Qualified => 'QualifiedLead',
                AdConversionEvent::Purchase => 'Purchase',
            },
            'event_time' => $conversion->occurredAt->getTimestamp(),
            'event_id' => $conversion->id,
            'action_source' => 'system_generated',
            'user_data' => array_filter([
                'lead_id' => $this->leadId($conversion),
                'fbc' => $clickId === null ? null : 'fb.1.'.$conversion->capturedAt->getTimestampMs().'.'.$clickId,
                'em' => $conversion->email === null ? null : [hash('sha256', mb_strtolower(trim($conversion->email)))],
                'ph' => $conversion->phone === null ? null : [hash('sha256', ltrim($conversion->phone, '+'))],
            ]),
            'custom_data' => [
                'event_source' => 'crm',
                'lead_event_source' => 'CRM',
                ...$this->value($conversion),
            ],
        ];
    }

    /**
     * An ad that opened a WhatsApp chat. Meta knows the customer by the click,
     * so nothing about the contact is sent.
     *
     * @return array<string, mixed>
     */
    private function whatsAppEvent(AdConversion $conversion): array
    {
        return array_filter([
            'event_name' => match ($conversion->event) {
                AdConversionEvent::Lead => 'LeadSubmitted',
                AdConversionEvent::Qualified => 'QualifiedLead',
                AdConversionEvent::Purchase => 'Purchase',
            },
            'event_time' => $conversion->occurredAt->getTimestamp(),
            'event_id' => $conversion->id,
            'action_source' => 'business_messaging',
            'messaging_channel' => 'whatsapp',
            'user_data' => [
                'whatsapp_business_account_id' => (string) $this->whatsAppConnection()?->setting('business_account_id'),
                'ctwa_clid' => $conversion->clickIds['ctwa_clid'],
            ],
            'custom_data' => $this->value($conversion),
        ]);
    }

    /**
     * @return array{value?: float, currency?: string}
     */
    private function value(AdConversion $conversion): array
    {
        return $conversion->value === null || $conversion->currency === null
            ? []
            : ['value' => (float) $conversion->value, 'currency' => $conversion->currency];
    }

    private function isWhatsApp(AdConversion $conversion): bool
    {
        return isset($conversion->clickIds['ctwa_clid']) && $this->whatsAppConnection() !== null;
    }

    private function whatsAppConnection(): ?IntegrationConnection
    {
        return $this->connections->forWebhook(WhatsAppChats::KEY);
    }

    /**
     * Meta refuses an event with a lead id that is not one of its own.
     */
    private function leadId(AdConversion $conversion): ?string
    {
        return $conversion->platform === MetaGraph::KEY && preg_match('/^\d{15,17}$/D', (string) $conversion->platformLeadId) === 1
            ? $conversion->platformLeadId
            : null;
    }
}
