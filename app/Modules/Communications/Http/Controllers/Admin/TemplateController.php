<?php

namespace App\Modules\Communications\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Actions\SetMessageTemplateActive;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\RenderedMessage;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Http\Requests\TemplateTextRequest;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Communications\Queries\PreviewRecords;
use App\Modules\Communications\Queries\PreviewTemplate;
use App\Modules\Communications\Queries\TemplateLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The template library (DES-0008 "Templates and merge fields", TASK-0093):
 * the texts of the messages to customers, by template and channel. The routes
 * require `communications.template.update`.
 */
class TemplateController extends Controller
{
    public function __construct(private readonly TemplateRegistry $templates) {}

    public function index(TemplateLibrary $library): Response
    {
        return Inertia::render('communications/admin/templates', ['modules' => $library->handle()]);
    }

    public function edit(Request $request, string $template, ChannelType $channel, TemplateLibrary $library, PreviewRecords $records, PreviewTemplate $previewTemplate): Response
    {
        $definition = $this->definition($template, $channel);
        $user = $this->actor($request);
        $text = $this->text($template, $channel);

        return Inertia::render('communications/admin/template', [
            'template' => [
                'key' => $definition->key,
                'channel' => $channel->value,
                'channelLabel' => __($channel->label()),
                'label' => __($definition->label),
                'subject' => $text->subject ?? '',
                'body' => $text->body ?? '',
                'hasText' => $text !== null,
                'isActive' => $text !== null && $text->is_active,
            ],
            'mergeFields' => $library->mergeFields($definition),
            'records' => $records->handle($user, $definition),
            'preview' => $text === null ? null : $this->savedPreview($previewTemplate, $user, $text),
        ]);
    }

    public function update(TemplateTextRequest $request, string $template, ChannelType $channel, SaveMessageTemplate $saveMessageTemplate): RedirectResponse
    {
        $definition = $this->definition($template, $channel);
        $text = $this->text($template, $channel);

        $saveMessageTemplate->handle(
            $this->actor($request),
            $template,
            $channel,
            $text->name ?? $definition->label,
            $request->subject(),
            $request->body(),
            $text->is_active ?? true,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':template saved.', ['template' => __($definition->label)])]);

        return to_route('communications.templates.edit', ['template' => $template, 'channel' => $channel]);
    }

    public function setActive(Request $request, string $template, ChannelType $channel, SetMessageTemplateActive $setMessageTemplateActive): RedirectResponse
    {
        $definition = $this->definition($template, $channel);
        $request->validate(['active' => ['required', 'boolean']]);
        $text = $setMessageTemplateActive->handle($this->actor($request), $template, $channel, $request->boolean('active'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $text->is_active
            ? __(':template is on.', ['template' => __($definition->label)])
            : __(':template is off.', ['template' => __($definition->label)]),
        ]);

        return to_route('communications.templates.index');
    }

    /**
     * The unsaved text as the customer would get it.
     */
    public function preview(TemplateTextRequest $request, string $template, ChannelType $channel, PreviewTemplate $previewTemplate, PreviewRecords $records): JsonResponse
    {
        $definition = $this->definition($template, $channel);
        $recordId = $request->recordId();
        $record = $recordId === null ? null : $records->find($definition, $recordId);

        if ($recordId !== null && $record === null) {
            throw ValidationException::withMessages(['record' => __('This record no longer exists.')]);
        }

        return response()->json($this->previewProps($previewTemplate->handle($this->actor($request), $template, $channel, $request->subject(), $request->body(), $record)));
    }

    /**
     * Null when the saved text uses something that is gone; the editor names
     * it as soon as the text is changed or saved.
     *
     * @return array{subject: string|null, html: string|null, text: string}|null
     */
    private function savedPreview(PreviewTemplate $previewTemplate, User $user, MessageTemplate $text): ?array
    {
        try {
            return $this->previewProps($previewTemplate->handle($user, $text->key, $text->channel, $text->subject, $text->body));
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

    /**
     * @return TemplateDefinition<*>
     */
    private function definition(string $key, ChannelType $channel): TemplateDefinition
    {
        $definition = $this->templates->available()[$key] ?? null;
        abort_if($definition === null || ! in_array($channel, $definition->channels, true), 404);

        return $definition;
    }

    private function text(string $key, ChannelType $channel): ?MessageTemplate
    {
        return MessageTemplate::query()->where('key', $key)->where('channel', $channel)->first();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
