<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\RenderedMessage;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Queries\PreviewRecords;
use App\Modules\Communications\Queries\PreviewTemplate;
use App\Modules\Communications\Queries\TemplateLibrary;
use App\Modules\Leads\Actions\RemoveEmailSequence;
use App\Modules\Leads\Actions\SaveEmailSequence;
use App\Modules\Leads\Actions\SetEmailSequenceActive;
use App\Modules\Leads\Automation\SendSequenceEmailStep;
use App\Modules\Leads\Http\Requests\EmailSequenceRequest;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Queries\EmailSequences;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The email sequences admin pages (DES-0025, #54). The routes require
 * `leads.email_sequence.update`. An archived sequence is gone.
 */
class EmailSequenceController extends Controller
{
    public function __construct(
        private readonly EmailSequences $sequences,
        private readonly TemplateRegistry $templates,
        private readonly TemplateLibrary $library,
        private readonly PreviewRecords $records,
        private readonly PreviewTemplate $previewTemplate,
        private readonly Settings $settings,
    ) {}

    public function index(): Response
    {
        return Inertia::render('leads/admin/email-sequences', ['sequences' => $this->sequences->handle()]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, EmailSequence $sequence): Response
    {
        abort_if($sequence->archived_at !== null, 404);

        return $this->form($request, $sequence);
    }

    public function store(EmailSequenceRequest $request, SaveEmailSequence $saveEmailSequence): RedirectResponse
    {
        $sequence = $saveEmailSequence->handle($this->actor($request), null, $request->sequenceData());
        $this->flash(__(':sequence added. Switch it on when it is ready.', ['sequence' => $sequence->name]));

        return to_route('leads.email-sequences.edit', $sequence);
    }

    public function update(EmailSequenceRequest $request, EmailSequence $sequence, SaveEmailSequence $saveEmailSequence): RedirectResponse
    {
        $sequence = $saveEmailSequence->handle($this->actor($request), $sequence, $request->sequenceData());
        $this->flash(__(':sequence saved.', ['sequence' => $sequence->name]));

        return to_route('leads.email-sequences.edit', $sequence);
    }

    public function setActive(Request $request, EmailSequence $sequence, SetEmailSequenceActive $setEmailSequenceActive): RedirectResponse
    {
        $request->validate(['active' => ['required', 'boolean']]);
        $sequence = $setEmailSequenceActive->handle($this->actor($request), $sequence, $request->boolean('active'));
        $this->flash($sequence->is_active
            ? __(':sequence is on.', ['sequence' => $sequence->name])
            : __(':sequence is off.', ['sequence' => $sequence->name]));

        return back(fallback: route('leads.email-sequences.index'));
    }

    public function remove(Request $request, EmailSequence $sequence, RemoveEmailSequence $removeEmailSequence): RedirectResponse
    {
        $removeEmailSequence->handle($this->actor($request), $sequence);
        $this->flash(__(':sequence deleted.', ['sequence' => $sequence->name]));

        return to_route('leads.email-sequences.index');
    }

    /**
     * An unsaved email as the customer would get it, with sample values or a deal.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'subject' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'record' => ['nullable', 'integer'],
        ]);

        $record = $request->filled('record') ? $this->records->find($this->definition(), $request->integer('record')) : null;

        if ($record === null && $request->filled('record')) {
            throw ValidationException::withMessages(['record' => __('This record no longer exists.')]);
        }

        $message = $this->previewTemplate->handle(
            $this->actor($request),
            SendSequenceEmailStep::TEMPLATE,
            ChannelType::Email,
            $request->string('subject')->toString(),
            $request->string('body')->toString(),
            $record,
            EmailSequence::PERMISSION,
        );

        return response()->json($this->previewProps($message));
    }

    /**
     * The first email with sample values; null when its text uses something
     * that is gone, which the form names as soon as it is saved.
     *
     * @return array{subject: string|null, html: string|null, text: string}|null
     */
    private function savedPreview(Request $request, ?EmailSequence $sequence): ?array
    {
        $email = $sequence?->emails->first();

        if ($email === null) {
            return null;
        }

        try {
            return $this->previewProps($this->previewTemplate->handle($this->actor($request), SendSequenceEmailStep::TEMPLATE, ChannelType::Email, $email->subject, $email->body, permission: EmailSequence::PERMISSION));
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * @return array{subject: string|null, html: string|null, text: string}
     */
    private function previewProps(RenderedMessage $message): array
    {
        return ['subject' => $message->subject, 'html' => $message->html, 'text' => $message->text];
    }

    private function form(Request $request, ?EmailSequence $sequence): Response
    {
        return Inertia::render('leads/admin/email-sequence', [
            'sequence' => $sequence === null ? null : $this->sequences->form($sequence),
            'stages' => $this->sequences->stages($sequence),
            'mergeFields' => $this->library->mergeFields($this->definition()),
            'records' => $this->records->handle($this->actor($request), $this->definition()),
            'timezone' => $this->settings->get(RegionalSettings::class)->timezone,
            'preview' => $this->savedPreview($request, $sequence),
            'emailsMax' => SaveEmailSequence::EMAILS_MAX,
        ]);
    }

    /**
     * @return TemplateDefinition<*>
     */
    private function definition(): TemplateDefinition
    {
        return $this->templates->get(SendSequenceEmailStep::TEMPLATE);
    }

    private function flash(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
