<?php

namespace App\Modules\Integrations\Adapters\Postmark;

use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Actions\RecordEmailBounce;
use App\Modules\Communications\Actions\RecordMessageDelivery;
use App\Modules\Communications\Actions\RecordSpamComplaint;
use App\Modules\Communications\Queries\ReportedEmail;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use Illuminate\Http\Request;

/**
 * What Postmark reports about an email (DES-0039): it arrived, it came back, it
 * was marked as spam, or the customer unsubscribed with Postmark's own link.
 */
class PostmarkWebhookHandler implements WebhookHandler
{
    private const string DELIVERY = 'Delivery';

    private const string BOUNCE = 'Bounce';

    private const string COMPLAINT = 'SpamComplaint';

    private const string SUBSCRIPTION = 'SubscriptionChange';

    /**
     * The parts of a report that are stored; not the subject, nor what the
     * other mail server said.
     */
    private const array KEPT = ['RecordType', 'ID', 'Type', 'MessageID', 'Email', 'Recipient', 'Inactive', 'DeliveredAt', 'BouncedAt', 'ChangedAt'];

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly ReportedEmail $reportedEmail,
        private readonly RecordMessageDelivery $recordDelivery,
        private readonly RecordEmailBounce $recordBounce,
        private readonly RecordSpamComplaint $recordComplaint,
        private readonly OptOutOfMarketing $optOut,
    ) {}

    /**
     * Postmark signs nothing. It sends the password the administrator entered
     * in the webhook, over https.
     */
    public function verify(Request $request): bool
    {
        $expected = $this->connections->forWebhook(PostmarkApi::KEY)?->secrets()->get('webhook_password');
        $given = $request->getPassword();

        return $expected !== null && is_string($given) && hash_equals($expected, $given);
    }

    /**
     * Only the emails of the CRM have a reference.
     */
    public function events(Request $request): array
    {
        $report = json_decode($request->getContent(), associative: true);
        $reference = is_array($report) ? ($report['Metadata'][PostmarkEmails::REFERENCE] ?? null) : null;

        if (! is_array($report) || ! is_string($reference) || ! $this->isOfUse($report)) {
            return [];
        }

        $type = $this->text($report, 'RecordType');
        $payload = [...array_intersect_key($report, array_flip(self::KEPT)), 'reference' => $reference];
        $id = in_array($type, [self::BOUNCE, self::COMPLAINT], true) && is_int($report['ID'] ?? null) ? "{$type}:{$report['ID']}" : '';

        return [new WebhookEvent($id, $type, $this->connections->forWebhook(PostmarkApi::KEY), json_encode($payload, JSON_THROW_ON_ERROR))];
    }

    public function headersToKeep(): array
    {
        return [];
    }

    public function process(WebhookCall $call): void
    {
        $report = $call->json();
        $reference = $this->text($report, 'reference');
        $address = $this->text($report, 'Email') ?: $this->text($report, 'Recipient');
        $message = $this->reportedEmail->find($reference, $address) ?? throw new WebhookIgnored('This is not about an email of the CRM.');
        $type = $this->text($report, 'Type');

        match ($call->event_type) {
            self::DELIVERY => $this->recordDelivery->handle($reference, null),
            self::BOUNCE => $this->recordBounce->handle($message, PostmarkErrors::bounceReason($type), isPermanent: ($report['Inactive'] ?? false) === true),
            self::COMPLAINT => $this->recordComplaint->handle($message),
            self::SUBSCRIPTION => $this->optOut->throughMessage($message),
            default => throw new WebhookIgnored('This is nothing the CRM uses.'),
        };
    }

    /**
     * Postmark also reports a bounce or complaint as a change of the
     * subscription; the report of its own says more. What somebody of the
     * business changed in Postmark is no wish of the customer.
     *
     * @param  array<array-key, mixed>  $report
     */
    private function isOfUse(array $report): bool
    {
        return match ($report['RecordType'] ?? null) {
            self::DELIVERY, self::COMPLAINT => true,
            self::BOUNCE => PostmarkErrors::isFinalBounce($this->text($report, 'Type')),
            self::SUBSCRIPTION => ($report['SuppressSending'] ?? null) === true
                && ($report['SuppressionReason'] ?? null) === 'ManualSuppression'
                && ($report['Origin'] ?? null) === 'Recipient',
            default => false,
        };
    }

    /**
     * @param  array<array-key, mixed>  $report
     */
    private function text(array $report, string $key): string
    {
        return is_string($report[$key] ?? null) ? $report[$key] : '';
    }
}
