<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * The records an admin can preview a template with: the newest ones it is
 * about that they may view.
 */
class PreviewRecords
{
    public const int LIMIT = 25;

    public function __construct(private readonly RecordTypeRegistry $recordTypes) {}

    /**
     * @param  TemplateDefinition<*>  $template
     * @return list<array{value: string, label: string}>
     */
    public function handle(User $user, TemplateDefinition $template): array
    {
        $model = new $template->subject;
        $title = $this->recordTypes->get($model->getMorphClass())?->title;

        if ($title === null) {
            return [];
        }

        $options = [];

        foreach ($model->newQuery()->with($model->isRelation('contact') ? ['contact'] : [])->latest($model->getKeyName())->limit(self::LIMIT)->get() as $record) {
            if (! $user->can('view', $record)) {
                continue;
            }

            $contact = $record->relationLoaded('contact') ? $record->getRelation('contact') : null;

            $options[] = [
                'value' => (string) $record->getKey(),
                'label' => $title($record).($contact instanceof Contact ? " · {$contact->display_name}" : ''),
            ];
        }

        return $options;
    }

    /**
     * @param  TemplateDefinition<*>  $template
     */
    public function find(TemplateDefinition $template, int $id): ?Model
    {
        return (new $template->subject)->newQuery()->find($id);
    }
}
