<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Jobs\ProcessLeadSubmission;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use Throwable;

/**
 * Takes in one post of a website form (DES-0007 "Lead capture", K8, #7):
 * checks the website, the honeypot, that somebody can be contacted and the
 * captcha, stores the attempt either way, and queues an accepted one. The
 * captcha comes last because it may call the provider.
 *
 * The caller checks that the source accepts submissions and limits the rate.
 */
class ReceiveFormSubmission
{
    /**
     * Fields that belong to web frameworks and the embedded form, not to the
     * visitor.
     */
    private const array IGNORED = ['_token' => true, '_method' => true, FormOptions::DRAFT_FIELD => true, FormOptions::CONSENT_FIELD => true];

    public function __construct(
        private readonly MapFormFields $mapFormFields,
        private readonly CheckCaptcha $checkCaptcha,
        private readonly KeepUnfinishedForm $keepUnfinishedForm,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  The posted fields as received
     */
    public function handle(LeadSource $source, array $input, ?string $origin, ?string $ip, ?string $userAgent): LeadSubmission
    {
        $options = FormOptions::of($source);
        $fields = FormFields::clean($input);
        $payload = array_diff_key($this->checkCaptcha->withoutTokens($fields), self::IGNORED);

        $rejection = $this->rejection($source, $options, $fields, $payload, $origin, $ip);

        $submission = LeadSubmission::query()->create([
            'source_id' => $source->id,
            'status' => $rejection?->status() ?? SubmissionStatus::Pending,
            'payload' => $payload,
            'rejection' => $rejection?->value,
            'ip_address' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr(mb_scrub($userAgent), 0, 255),
            'received_at' => now(),
            'processed_at' => $rejection === null ? null : now(),
        ]);

        if ($rejection === null) {
            $this->keepUnfinishedForm->forget($source, $fields);
            $this->queue($submission);
        }

        return $submission;
    }

    /**
     * @param  array<string, string|int|float|bool|list<string|int|float|bool>>  $fields
     * @param  array<string, string|int|float|bool|list<string|int|float|bool>>  $payload
     */
    private function rejection(LeadSource $source, FormOptions $options, array $fields, array $payload, ?string $origin, ?string $ip): ?RejectionReason
    {
        return match (true) {
            ! $options->allowsOrigin($origin) => RejectionReason::WebsiteNotAllowed,
            array_key_exists($options->honeypot, $fields) => RejectionReason::Honeypot,
            ! $this->mapFormFields->handle($source, $payload)->contact->identifiesSomeone() => RejectionReason::NoContactDetails,
            $options->requiresCaptcha => $this->checkCaptcha->handle($source, $fields, $ip),
            default => null,
        };
    }

    /**
     * The post is stored, so a queue in trouble is not the visitor's
     * problem: `leads:submissions:retry` picks it up later.
     */
    private function queue(LeadSubmission $submission): void
    {
        try {
            ProcessLeadSubmission::dispatch($submission->id);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
