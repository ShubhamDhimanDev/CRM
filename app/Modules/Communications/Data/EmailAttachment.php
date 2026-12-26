<?php

namespace App\Modules\Communications\Data;

/**
 * A file of an email in a mailbox. The CRM keeps this description only; the
 * file is fetched when somebody opens it (DES-0012 question 4).
 */
final readonly class EmailAttachment
{
    /**
     * @param  string  $id  The part of the email, as the provider names it for as long as the email exists
     * @param  string|null  $contentId  For an image the text shows with `cid:`
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $type,
        public int $size,
        public ?string $contentId = null,
    ) {}

    /**
     * @return array{id: string, name: string, type: string, size: int, content_id: string|null}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'type' => $this->type, 'size' => $this->size, 'content_id' => $this->contentId];
    }
}
