<?php

namespace App\Modules\Platform\Data;

/**
 * One record the quick search found (DES-0007 "Quick search").
 */
final readonly class SearchResult
{
    /**
     * @param  string  $title  The record's name
     * @param  string|null  $detail  What tells it apart, such as an email or a stage
     * @param  string  $url  Its page, a path without the host
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?string $detail,
        public string $url,
    ) {}

    /**
     * @return array{id: int, title: string, detail: string|null, url: string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'detail' => $this->detail, 'url' => $this->url];
    }
}
