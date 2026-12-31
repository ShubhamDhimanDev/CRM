<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Leads\Actions\ArchiveLeadSource;
use App\Modules\Leads\Actions\LeadSourceRules;
use App\Modules\Leads\Actions\RotateFormKey;
use App\Modules\Leads\Actions\SaveLeadSource;
use App\Modules\Leads\Actions\SetLeadSourceActive;
use App\Modules\Leads\Actions\TakeInRefusedLeads;
use App\Modules\Leads\Actions\UnarchiveLeadSource;
use App\Modules\Leads\Contracts\AdLeadSource;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Http\Requests\LeadSourceRequest;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\AdPlatforms;
use App\Modules\Leads\Queries\EmbeddedForm;
use App\Modules\Leads\Queries\FieldTargetOptions;
use App\Modules\Leads\Queries\FormFinder;
use App\Modules\Pipelines\Queries\ActivePipelines;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The lead sources and website forms admin pages (DES-0007 K18, TASK-0077).
 * Routes require `leads.source.update`.
 */
class LeadSourceController extends Controller
{
    public function __construct(
        private readonly TakeInRefusedLeads $takeInRefusedLeads,
        private readonly FormFinder $formFinder,
    ) {}

    public function index(AdPlatforms $adPlatforms): Response
    {
        return Inertia::render('leads/admin/sources', [
            'adPlatforms' => array_map(fn (AdLeadSource $platform): string => $platform->label(), $adPlatforms->withForms()),
            'sources' => LeadSource::query()->with('pipeline')->orderBy('name')->orderBy('id')->get()->map(fn (LeadSource $source): array => [
                'id' => $source->id,
                'name' => $source->name,
                'type' => $source->type->value,
                'typeLabel' => __($source->type->label()),
                'pipeline' => $source->pipeline?->name,
                'fields' => count($source->field_map ?? []),
                'isActive' => $source->is_active,
                'isBuiltIn' => $source->isBuiltIn(),
                'isArchived' => $source->archived_at !== null,
            ])->values()->all(),
        ]);
    }

    public function create(FieldTargetOptions $targets, EmbeddedForm $embeddedForm, ActivePipelines $pipelines, Settings $settings): Response
    {
        return $this->page(null, $targets, $embeddedForm, $pipelines, $settings);
    }

    public function edit(LeadSource $source, FieldTargetOptions $targets, EmbeddedForm $embeddedForm, ActivePipelines $pipelines, Settings $settings): Response
    {
        return $this->page($source, $targets, $embeddedForm, $pipelines, $settings);
    }

    public function store(LeadSourceRequest $request, SaveLeadSource $saveLeadSource): RedirectResponse
    {
        $source = $saveLeadSource->handle($this->actor($request), null, $request->sourceData());
        $this->toast(__(':source added. Switch it on when it is ready.', ['source' => $source->name]));

        return to_route('leads.sources.edit', $source);
    }

    public function update(LeadSourceRequest $request, LeadSource $source, SaveLeadSource $saveLeadSource): RedirectResponse
    {
        $source = $saveLeadSource->handle($this->actor($request), $source, $request->sourceData());
        $this->toast(__(':source saved.', ['source' => $source->name]));

        return to_route('leads.sources.edit', $source);
    }

    public function setActive(Request $request, LeadSource $source, SetLeadSourceActive $setLeadSourceActive): RedirectResponse
    {
        $request->validate(['active' => ['required', 'boolean']]);
        $source = $setLeadSourceActive->handle($source, $request->boolean('active'));
        $this->toast($source->is_active ? __(':source is on.', ['source' => $source->name]) : __(':source is off.', ['source' => $source->name]));

        return back(fallback: route('leads.sources.index'));
    }

    public function rotateKey(Request $request, LeadSource $source, RotateFormKey $rotateFormKey): RedirectResponse
    {
        $source = $rotateFormKey->handle($this->actor($request), $source);
        $this->toast(__('New key made. Put the new code on the website.'));

        return to_route('leads.sources.edit', $source);
    }

    /**
     * Takes in the leads that came while the form was off.
     */
    public function takeInRefused(LeadSource $source): RedirectResponse
    {
        $count = $this->takeInRefusedLeads->handle($source);
        $this->toast(trans_choice(':count lead is being taken in.|:count leads are being taken in.', $count));

        return to_route('leads.sources.edit', $source);
    }

    public function archive(LeadSource $source, ArchiveLeadSource $archiveLeadSource): RedirectResponse
    {
        $source = $archiveLeadSource->handle($source);
        $this->toast(__(':source archived.', ['source' => $source->name]));

        return to_route('leads.sources.index');
    }

    public function unarchive(LeadSource $source, UnarchiveLeadSource $unarchiveLeadSource): RedirectResponse
    {
        $source = $unarchiveLeadSource->handle($source);
        $this->toast(__(':source restored. It is switched off.', ['source' => $source->name]));

        return to_route('leads.sources.index');
    }

    private function page(?LeadSource $source, FieldTargetOptions $targets, EmbeddedForm $embeddedForm, ActivePipelines $pipelines, Settings $settings): Response
    {
        $type = $source->type ?? SourceType::Form;
        $pipelineOptions = array_map(fn (array $pipeline): array => ['value' => (string) $pipeline['id'], 'label' => $pipeline['name']], $pipelines->options());

        // An archived pipeline the source still uses stays in the list.
        if ($source?->pipeline !== null && ! in_array((string) $source->pipeline->id, array_column($pipelineOptions, 'value'), true)) {
            $pipelineOptions[] = ['value' => (string) $source->pipeline->id, 'label' => __(':pipeline (archived)', ['pipeline' => $source->pipeline->name])];
        }

        return Inertia::render('leads/admin/source', [
            'type' => $type->value,
            'source' => $source === null ? null : $this->values($source),
            'website' => $source === null || $type !== SourceType::Form ? null : [
                'snippet' => $embeddedForm->snippet($source),
                'address' => route('leads.capture.store', ['publicKey' => $source->public_key]),
            ],
            'refusedLeads' => $source === null || $type !== SourceType::AdPlatform ? 0 : $this->takeInRefusedLeads->count($source),
            'targets' => $targets->groups($source->field_map ?? []),
            'pipelines' => $pipelineOptions,
            'channels' => array_map(
                fn (array $channel): array => ['value' => $channel['key'], 'label' => $channel['label']],
                $settings->get(LeadChannelsSettings::class)->channels,
            ),
            'finder' => [
                'isAvailable' => $this->formFinder->isAvailable(),
                'fields' => $this->formFinder->fieldOptions($source === null ? [] : FormOptions::of($source)->finderFields),
                'maxFields' => LeadSourceRules::FINDER_FIELDS_MAX,
            ],
            'isCaptchaConnected' => $embeddedForm->captcha() !== null,
            'defaultHoneypot' => FormOptions::DEFAULT_HONEYPOT,
            'defaultConsentText' => __(FormOptions::DEFAULT_CONSENT_TEXT),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function values(LeadSource $source): array
    {
        $options = FormOptions::of($source);
        $defaultChannel = $source->options['default_channel'] ?? null;
        $defaultTags = $source->options['default_tags'] ?? null;

        return [
            'id' => $source->id,
            'name' => $source->name,
            'pipelineId' => $source->pipeline_id,
            'isActive' => $source->is_active,
            'isArchived' => $source->archived_at !== null,
            'fields' => $this->fields($source, $options),
            'defaultTags' => is_array($defaultTags) ? array_values(array_filter($defaultTags, is_string(...))) : [],
            'defaultChannel' => is_string($defaultChannel) ? $defaultChannel : null,
            'captcha' => $options->requiresCaptcha,
            'honeypot' => $options->honeypot,
            'allowedOrigins' => $options->allowedOrigins,
            'successUrl' => $options->successUrl,
            'submitLabel' => $options->submitLabel,
            'keepUnfinished' => $options->keepsUnfinished,
            'consentText' => $options->consentText,
            'finder' => $options->hasFinder,
            'finderFields' => $options->finderFields,
            'finderPrices' => $options->finderShowsPrices,
        ];
    }

    /**
     * In the order the form shows them.
     *
     * @return list<array{name: string, target: string, label: string|null, required: bool}>
     */
    private function fields(LeadSource $source, FormOptions $options): array
    {
        $fieldMap = $source->field_map ?? [];
        $fields = [];

        foreach (array_unique([...array_keys($options->fields), ...array_keys($fieldMap)]) as $name) {
            if (isset($fieldMap[$name])) {
                $fields[] = [
                    'name' => (string) $name,
                    'target' => $fieldMap[$name],
                    'label' => $options->fields[$name]['label'] ?? null,
                    'required' => $options->fields[$name]['required'] ?? false,
                ];
            }
        }

        return $fields;
    }

    private function toast(string $message): void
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
