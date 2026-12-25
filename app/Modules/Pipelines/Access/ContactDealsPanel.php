<?php

namespace App\Modules\Pipelines\Access;

use App\Models\User;
use App\Modules\Contacts\Data\ContactPanel;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Platform\Contracts\Settings;

/**
 * The deals panel on the contact page (TASK-0068): the contact's deals the
 * user can see, open ones first, newest first, at most 20. The heading
 * comes from `pipelines.labels` in the props, read per request.
 */
class ContactDealsPanel
{
    public const int LIMIT = 20;

    public function __construct(private readonly Settings $settings) {}

    public function panel(): ContactPanel
    {
        return new ContactPanel(
            key: 'pipelines.deals',
            label: 'Deals',
            module: PipelinesModule::key(),
            component: 'pipelines/contact-deals',
            props: $this->props(...),
            order: 10,
            permission: Deal::VIEW_PERMISSION,
        );
    }

    /**
     * @return array{deals: list<array{id: int, title: string, status: string, stage: string, value: string|null, owner: string|null}>, total: int, labels: array{singular: string, plural: string}}
     */
    public function props(Contact $contact, User $user): array
    {
        $query = Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION)->where('contact_id', $contact->id);
        $deals = (clone $query)
            ->with(['stage:id,name', 'owner:id,name'])
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
        $rows = [];

        foreach ($deals as $deal) {
            $rows[] = [
                'id' => $deal->id,
                'title' => $deal->title,
                'status' => $deal->status->value,
                'stage' => $deal->stage->name,
                'value' => $deal->value?->storageValue(),
                'owner' => $deal->owner?->name,
            ];
        }

        $labels = $this->settings->get(PipelineLabelsSettings::class);

        return [
            'deals' => $rows,
            'total' => $query->count(),
            'labels' => ['singular' => $labels->singular, 'plural' => $labels->plural],
        ];
    }
}
