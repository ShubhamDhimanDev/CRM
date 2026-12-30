<?php

namespace App\Modules\Communications\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Actions\CopyEmailCampaign;
use App\Modules\Communications\Actions\DeleteEmailCampaign;
use App\Modules\Communications\Actions\SaveEmailCampaign;
use App\Modules\Communications\Actions\SendCampaignTest;
use App\Modules\Communications\Actions\StartEmailCampaign;
use App\Modules\Communications\Actions\StopEmailCampaign;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\RenderedMessage;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Http\Requests\EmailCampaignRequest;
use App\Modules\Communications\Http\Requests\TemplateTextRequest;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Queries\CampaignAudience;
use App\Modules\Communications\Queries\EmailCampaigns;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Communications\Queries\PreviewTemplate;
use App\Modules\Communications\Queries\TemplateLibrary;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Queries\ListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The campaigns admin pages (DES-0033, DES-0034, #56). The routes require
 * `communications.campaign.send`.
 */
class EmailCampaignController extends Controller
{
    public function __construct(
        private readonly EmailCampaigns $campaigns,
        private readonly CampaignAudience $audience,
        private readonly TemplateRegistry $templates,
        private readonly TemplateLibrary $library,
        private readonly PreviewTemplate $previewTemplate,
        private readonly MessageChannels $channels,
        private readonly Settings $settings,
    ) {}

    public function index(): Response
    {
        return Inertia::render('communications/admin/campaigns', ['campaigns' => $this->campaigns->handle(), 'canSendSms' => $this->channels->has(ChannelType::Sms)]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    /**
     * A draft to write, or what became of a campaign.
     */
    public function show(Request $request, EmailCampaign $campaign): Response
    {
        if ($campaign->status === CampaignStatus::Draft) {
            return $this->form($request, $campaign);
        }

        $user = $this->actor($request);

        return Inertia::render('communications/admin/campaign-results', [
            'campaign' => $this->campaigns->detail($campaign),
            'audience' => $this->audienceOf($user, $campaign->filters, $campaign->channel),
            'preview' => $this->savedPreview($user, $campaign),
            ...$this->pace(),
        ]);
    }

    public function store(EmailCampaignRequest $request, SaveEmailCampaign $saveEmailCampaign): RedirectResponse
    {
        $campaign = $saveEmailCampaign->handle($this->actor($request), null, $request->campaignData());
        $this->flash(__(':campaign added. Nothing is sent yet.', ['campaign' => $campaign->name]));

        return to_route('communications.campaigns.show', $campaign);
    }

    public function update(EmailCampaignRequest $request, EmailCampaign $campaign, SaveEmailCampaign $saveEmailCampaign): RedirectResponse
    {
        $campaign = $saveEmailCampaign->handle($this->actor($request), $campaign, $request->campaignData());
        $this->flash(__(':campaign saved.', ['campaign' => $campaign->name]));

        return to_route('communications.campaigns.show', $campaign);
    }

    /**
     * Now, or at a time in the timezone of the install.
     */
    public function send(Request $request, EmailCampaign $campaign, StartEmailCampaign $startEmailCampaign): RedirectResponse
    {
        $request->validate(['scheduled_at' => ['nullable', 'date_format:Y-m-d\TH:i']], ['scheduled_at.date_format' => __('Enter a date and time.')]);
        $at = $request->filled('scheduled_at')
            ? CarbonImmutable::parse($request->string('scheduled_at')->toString(), $this->settings->get(RegionalSettings::class)->timezone)->utc()
            : null;
        $campaign = $startEmailCampaign->handle($this->actor($request), $campaign, $at);
        $this->flash($at === null
            ? __(':campaign is being sent.', ['campaign' => $campaign->name])
            : __(':campaign is scheduled.', ['campaign' => $campaign->name]));

        return to_route('communications.campaigns.show', $campaign);
    }

    public function stop(EmailCampaign $campaign, StopEmailCampaign $stopEmailCampaign): RedirectResponse
    {
        $campaign = $stopEmailCampaign->handle($campaign);
        $this->flash($campaign->status === CampaignStatus::Draft
            ? __(':campaign is a draft again.', ['campaign' => $campaign->name])
            : __(':campaign is paused.', ['campaign' => $campaign->name]));

        return to_route('communications.campaigns.show', $campaign);
    }

    public function resume(Request $request, EmailCampaign $campaign, StartEmailCampaign $startEmailCampaign): RedirectResponse
    {
        $campaign = $startEmailCampaign->resume($this->actor($request), $campaign);
        $this->flash(__(':campaign is being sent.', ['campaign' => $campaign->name]));

        return to_route('communications.campaigns.show', $campaign);
    }

    public function test(Request $request, EmailCampaign $campaign, SendCampaignTest $sendCampaignTest): RedirectResponse
    {
        $user = $this->actor($request);
        $sendCampaignTest->handle($user, $campaign);
        $this->flash(__('Test sent to :address.', ['address' => $campaign->channel === ChannelType::Email ? $user->email : $user->phone]));

        return to_route('communications.campaigns.show', $campaign);
    }

    public function copy(Request $request, EmailCampaign $campaign, CopyEmailCampaign $copyEmailCampaign): RedirectResponse
    {
        $copy = $copyEmailCampaign->handle($this->actor($request), $campaign);
        $this->flash(__(':campaign added. Nothing is sent yet.', ['campaign' => $copy->name]));

        return to_route('communications.campaigns.show', $copy);
    }

    public function remove(EmailCampaign $campaign, DeleteEmailCampaign $deleteEmailCampaign): RedirectResponse
    {
        $deleteEmailCampaign->handle($campaign);
        $this->flash(__(':campaign deleted.', ['campaign' => $campaign->name]));

        return to_route('communications.campaigns.index');
    }

    /**
     * An unsaved text as the customer would get it, with sample values.
     */
    public function preview(TemplateTextRequest $request): JsonResponse
    {
        return response()->json($this->previewProps($this->rendered($this->actor($request), $this->channelOf($request), $request->subject(), $request->body())));
    }

    /**
     * Who the filters find, before they are saved.
     */
    public function audience(Request $request): JsonResponse
    {
        $request->validate(['filters' => ['nullable', 'array', 'list', 'max:'.ListQuery::MAX_FILTERS]]);

        return response()->json($this->audienceProps($this->actor($request), $request->array('filters'), $this->channelOf($request)));
    }

    private function form(Request $request, ?EmailCampaign $campaign): Response
    {
        $user = $this->actor($request);
        $channel = $campaign === null ? $this->channelOf($request) : $campaign->channel;

        return Inertia::render('communications/admin/campaign', [
            'channel' => $channel->value,
            'canSend' => $this->channels->has($channel),
            'campaign' => $campaign === null ? null : [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'subject' => $campaign->subject,
                'body' => $campaign->body,
                'filters' => $campaign->filters,
            ],
            'audience' => $this->audienceOf($user, $campaign === null ? [] : $campaign->filters, $channel) ?? $this->audienceProps($user, [], $channel),
            'hasBrokenFilters' => $campaign !== null && $this->audienceOf($user, $campaign->filters, $channel) === null,
            'mergeFields' => $this->library->mergeFields($this->templates->get(EmailCampaign::TEMPLATE)),
            'preview' => $campaign === null ? null : $this->savedPreview($user, $campaign),
            'testAddress' => $channel === ChannelType::Email ? $user->email : $user->phone,
            ...$this->pace(),
        ]);
    }

    /**
     * Null when a filter no longer works.
     *
     * @param  array<array-key, mixed>  $filters
     * @return array{counts: array<string, int>, filters: list<array<string, mixed>>, active: list<array<string, mixed>>}|null
     */
    private function audienceOf(User $user, array $filters, ChannelType $channel): ?array
    {
        try {
            return $this->audienceProps($user, $filters, $channel);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * @param  array<array-key, mixed>  $filters
     * @return array{counts: array<string, int>, filters: list<array<string, mixed>>, active: list<array<string, mixed>>}
     *
     * @throws ValidationException
     */
    private function audienceProps(User $user, array $filters, ChannelType $channel): array
    {
        $state = $this->audience->resolve($user, $filters);

        return [
            'counts' => $this->audience->counts($user, $state, $channel),
            'filters' => $this->audience->filters($user, $state),
            'active' => $this->audience->stored($state),
        ];
    }

    /**
     * Null when the text uses something that is gone, which the form names as
     * soon as it is saved.
     *
     * @return array{subject: string|null, html: string|null, text: string}|null
     */
    private function savedPreview(User $user, EmailCampaign $campaign): ?array
    {
        try {
            return $this->previewProps($this->rendered($user, $campaign->channel, $campaign->subject, $campaign->body));
        } catch (ValidationException) {
            return null;
        }
    }

    private function rendered(User $user, ChannelType $channel, string $subject, string $body): RenderedMessage
    {
        return $this->previewTemplate->handle($user, EmailCampaign::TEMPLATE, $channel, $subject, $body, permission: EmailCampaign::PERMISSION);
    }

    /**
     * @return array{subject: string|null, html: string|null, text: string}
     */
    private function previewProps(RenderedMessage $message): array
    {
        return ['subject' => $message->subject, 'html' => $message->html, 'text' => $message->text];
    }

    /**
     * @return array{timezone: string, emailsPerHour: int}
     */
    private function pace(): array
    {
        return [
            'timezone' => $this->settings->get(RegionalSettings::class)->timezone,
            'emailsPerHour' => $this->settings->get(FollowUpSettings::class)->campaign_emails_per_hour,
        ];
    }

    /**
     * What a new campaign, its preview and its audience are for.
     */
    private function channelOf(Request $request): ChannelType
    {
        return $request->enum('channel', ChannelType::class) ?? ChannelType::Email;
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
