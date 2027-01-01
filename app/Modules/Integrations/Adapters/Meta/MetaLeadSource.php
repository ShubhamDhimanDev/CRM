<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Integrations\Queries\ProviderApp;
use App\Modules\Leads\Contracts\AdLeadSource;
use App\Modules\Leads\Contracts\AdPlatformFailed;
use App\Modules\Leads\Data\AdForm;
use App\Modules\Leads\Data\AdFormQuestion;
use App\Modules\Leads\Data\AdLead;
use App\Modules\Leads\Data\FormFields;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * The lead forms and leads of the connected Facebook page, those of
 * Instagram ads included (#8, #9).
 */
class MetaLeadSource implements AdLeadSource
{
    /**
     * What Meta documents for every lead.
     */
    private const string LEAD_FIELDS = 'id,created_time,ad_id,form_id,field_data';

    /**
     * Names and ids that depend on the permissions for ads.
     */
    private const string AD_FIELDS = 'ad_name,adset_id,adset_name,campaign_id,campaign_name';

    /**
     * An unknown field, and two ways of a missing permission.
     */
    private const array FIELD_REFUSED = ['100', '10', '200'];

    private const string FORM_FIELDS = 'id,name,status,questions';

    private const int MAX_FORM_REQUESTS = 20;

    /**
     * Where the answers to Meta's own questions usually go.
     */
    private const array TARGETS = [
        'FULL_NAME' => 'contact.first_name',
        'FIRST_NAME' => 'contact.first_name',
        'LAST_NAME' => 'contact.last_name',
        'EMAIL' => 'contact.email',
        'WORK_EMAIL' => 'contact.email',
        'PHONE' => 'contact.phone',
        'PHONE_OTP' => 'contact.phone',
        'USER_PROVIDED_PHONE_NUMBER' => 'contact.phone',
        'WHATSAPP_NUMBER' => 'contact.phone',
        'WORK_PHONE_NUMBER' => 'contact.phone',
        'STREET_ADDRESS' => 'contact.address_line1',
        'ADDRESS_LINE_TWO' => 'contact.address_line2',
        'CITY' => 'contact.locality',
        'STATE' => 'contact.region',
        'PROVINCE' => 'contact.region',
        'ZIP' => 'contact.postcode',
        'POST_CODE' => 'contact.postcode',
        'COUNTRY' => 'contact.country_code',
    ];

    public function __construct(
        private readonly MetaGraph $graph,
        private readonly ActiveConnection $connections,
        private readonly ProviderApp $apps,
    ) {}

    public function key(): string
    {
        return MetaGraph::KEY;
    }

    public function label(): string
    {
        return 'Meta';
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(MetaGraph::KEY) && $this->apps->for(MetaGraph::KEY) !== null;
    }

    public function canListForms(): bool
    {
        return true;
    }

    public function listForms(): array
    {
        $forms = [];
        $after = null;

        for ($request = 0; $request < self::MAX_FORM_REQUESTS; $request++) {
            $answer = $this->ask(fn (IntegrationConnection $connection): string => "{$connection->external_account_id}/leadgen_forms", array_filter([
                'fields' => self::FORM_FIELDS,
                'limit' => '50',
                'after' => $after,
            ], is_string(...)));
            $page = $answer->json('data');

            foreach (is_array($page) ? $page : [] as $form) {
                $form = $this->form($form);

                if ($form !== null) {
                    $forms[] = $form;
                }
            }

            $after = $answer->json('paging.cursors.after');

            if ($answer->json('paging.next') === null || ! is_string($after)) {
                break;
            }
        }

        return $forms;
    }

    public function findForm(string $formId): ?AdForm
    {
        return ctype_digit($formId)
            ? $this->form($this->ask(fn (): string => $formId, ['fields' => self::FORM_FIELDS])->json())
            : null;
    }

    /**
     * Also while the last health check failed: trying is what brings a lead
     * in once Meta answers again.
     *
     * @throws IntegrationRequestFailed
     */
    public function fetchLead(string $externalId): AdLead
    {
        if (! ctype_digit($externalId)) {
            throw new RuntimeException('Not a lead id of Meta.');
        }

        [$app, $connection] = $this->access(isUserWaiting: false);

        try {
            $lead = $this->get($app, $connection, $externalId, ['fields' => self::LEAD_FIELDS.','.self::AD_FIELDS])->json();
        } catch (IntegrationRequestFailed $exception) {
            if (! in_array($exception->errorCode, self::FIELD_REFUSED, true)) {
                throw $exception;
            }

            // The answers matter more than the name of the campaign.
            $lead = $this->get($app, $connection, $externalId, ['fields' => self::LEAD_FIELDS])->json();
        }

        $lead = is_array($lead) ? $lead : [];
        $formId = $this->text($lead['form_id'] ?? null);

        if ($this->text($lead['id'] ?? null) !== $externalId || $formId === null) {
            throw new RuntimeException('Meta did not send the lead.');
        }

        return new AdLead(
            id: $externalId,
            formId: $formId,
            answers: $this->answers($lead['field_data'] ?? null),
            campaignId: $this->text($lead['campaign_id'] ?? null),
            campaignName: $this->text($lead['campaign_name'] ?? null),
            adsetId: $this->text($lead['adset_id'] ?? null),
            adsetName: $this->text($lead['adset_name'] ?? null),
            adId: $this->text($lead['ad_id'] ?? null),
            adName: $this->text($lead['ad_name'] ?? null),
        );
    }

    /**
     * @return array<string, string|list<string>>
     */
    private function answers(mixed $fieldData): array
    {
        $answers = [];

        foreach (is_array($fieldData) ? $fieldData : [] as $field) {
            $name = is_array($field) && is_string($field['name'] ?? null) ? FormFields::name($field['name']) : '';
            $given = is_array($field) && is_array($field['values'] ?? null) ? $field['values'] : [];
            $values = array_values(array_filter(array_map($this->text(...), $given), is_string(...)));

            if ($name !== '' && $values !== []) {
                $answers[$name] = count($values) === 1 ? $values[0] : $values;
            }
        }

        return $answers;
    }

    private function form(mixed $form): ?AdForm
    {
        $id = is_array($form) ? $this->text($form['id'] ?? null) : null;

        if (! is_array($form) || $id === null) {
            return null;
        }

        return new AdForm($id, $this->text($form['name'] ?? null), ($form['status'] ?? 'ACTIVE') === 'ACTIVE', $this->questions($form['questions'] ?? null));
    }

    /**
     * The questions, each followed by those that depend on its answer.
     *
     * @return list<AdFormQuestion>
     */
    private function questions(mixed $given): array
    {
        $questions = [];

        foreach (is_array($given) ? $given : [] as $question) {
            if (! is_array($question)) {
                continue;
            }

            $name = $this->text($question['key'] ?? $question['field_key'] ?? null);

            if ($name !== null) {
                $questions[] = new AdFormQuestion(
                    $name,
                    $this->text($question['label'] ?? $question['name'] ?? null),
                    self::TARGETS[$this->text($question['type'] ?? null) ?? ''] ?? null,
                );
            }

            array_push($questions, ...$this->questions($question['dependent_conditional_questions'] ?? null));
        }

        return $questions;
    }

    /**
     * A question an administrator is waiting for, or that can do without an
     * answer.
     *
     * @param  callable(IntegrationConnection): string  $path
     * @param  array<string, string>  $parameters
     *
     * @throws AdPlatformFailed
     */
    private function ask(callable $path, array $parameters): Response
    {
        try {
            [$app, $connection] = $this->access(isUserWaiting: true);

            return $this->get($app, $connection, $path($connection), $parameters, userIsWaiting: true);
        } catch (IntegrationRequestFailed $exception) {
            throw new AdPlatformFailed($exception->getMessage(), previous: $exception);
        }
    }

    /**
     * @return array{IntegrationApp, IntegrationConnection}
     *
     * @throws RuntimeException
     */
    private function access(bool $isUserWaiting): array
    {
        $app = $this->apps->for(MetaGraph::KEY);
        $connection = $this->connections->forWebhook(MetaGraph::KEY);

        if ($app === null || $connection === null) {
            throw $isUserWaiting ? new AdPlatformFailed(__('Meta is not connected.')) : new RuntimeException('Meta is not connected.');
        }

        return [$app, $connection];
    }

    /**
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    private function get(IntegrationApp $app, IntegrationConnection $connection, string $path, array $parameters, bool $userIsWaiting = false): Response
    {
        return $this->graph->withToken($app, (string) $connection->secrets()->get('page_token'), 'GET', $path, $parameters, $connection, $userIsWaiting);
    }

    private function text(mixed $value): ?string
    {
        return (is_string($value) || is_int($value)) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
