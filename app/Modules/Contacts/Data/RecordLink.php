<?php

namespace App\Modules\Contacts\Data;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A record named on the page to erase a contact (DES-0013): why it cannot be
 * erased yet, or a document that stays. Which record it is, is only shown to
 * somebody who may open it.
 */
final readonly class RecordLink
{
    /**
     * @param  string  $label  What it is about, without names
     * @param  Model|null  $record  Its policy decides who sees name and link
     * @param  string|null  $name  Which one, such as the title or number
     */
    public function __construct(
        public string $label,
        public ?Model $record = null,
        public ?string $name = null,
        public ?string $url = null,
    ) {}

    /**
     * @return array{label: string, name: string|null, url: string|null}
     */
    public function toArray(User $user): array
    {
        $isVisible = $this->record !== null && $user->can('view', $this->record);

        return [
            'label' => $this->label,
            'name' => $isVisible ? $this->name : null,
            'url' => $isVisible ? $this->url : null,
        ];
    }
}
