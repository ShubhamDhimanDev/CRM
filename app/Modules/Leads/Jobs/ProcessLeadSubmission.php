<?php

namespace App\Modules\Leads\Jobs;

use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Actions\MapFormFields;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Platform\Enums\ContextKey;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Makes a lead of a stored form post (DES-0007 "Lead capture", K8) on the
 * `default` queue. Unique per submission and carries the id only. The field
 * map is read when the job runs, so a corrected map counts on a retry.
 *
 * Five tries with growing waits; what the CRM's own rules refuse, such as a
 * missing pipeline, is not tried again. Then the submission is `failed`, and
 * `RetryLeadSubmission` can process it later.
 *
 * What goes wrong may quote the visitor's details, so only the class and
 * place of an unknown exception are kept.
 */
class ProcessLeadSubmission implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * Seconds the uniqueness lock lasts if the job is lost: longer than all
     * tries with their waits.
     */
    public int $uniqueFor = 3600;

    public function __construct(public int $submissionId)
    {
        $this->onQueue(QueueName::Default->value);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->submissionId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(MapFormFields $mapFormFields, CaptureLead $captureLead): void
    {
        $submission = LeadSubmission::query()->with('source')->find($this->submissionId);

        if ($submission === null || $submission->status !== SubmissionStatus::Pending) {
            return;
        }

        try {
            Context::scope(
                fn () => $captureLead->handle($submission, $mapFormFields->handle($submission->source, $submission->payload)),
                hidden: [ContextKey::Origin->value => "Form: {$submission->source->name}"],
            );
        } catch (Throwable $exception) {
            if ($exception instanceof ValidationException) {
                $message = $exception->validator->errors()->first();
                $this->storeError($submission, $message);
                $this->fail(new RuntimeException($message));

                return;
            }

            $message = 'Processing the form post failed ('.class_basename($exception).').';

            Log::error('Processing a form post threw an exception.', [
                'lead_submission_id' => $submission->id,
                'exception' => $exception::class,
                'at' => Str::after($exception->getFile(), base_path()).':'.$exception->getLine(),
            ]);
            $this->storeError($submission, $message);

            throw new RuntimeException($message);
        }
    }

    /**
     * The last try failed, or the worker gave up on the job.
     */
    public function failed(?Throwable $exception): void
    {
        $submission = LeadSubmission::query()->find($this->submissionId);

        if ($submission === null || $submission->status !== SubmissionStatus::Pending) {
            return;
        }

        $submission->update([
            'status' => SubmissionStatus::Failed,
            'rejection' => $submission->rejection ?? 'The worker stopped before it was processed.',
            'processed_at' => now(),
        ]);
    }

    private function storeError(LeadSubmission $submission, string $message): void
    {
        LeadSubmission::query()
            ->whereKey($submission->id)
            ->where('status', SubmissionStatus::Pending)
            ->update(['rejection' => mb_substr($message, 0, 255)]);
    }
}
