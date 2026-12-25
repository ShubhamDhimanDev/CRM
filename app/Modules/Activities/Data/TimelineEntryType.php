<?php

namespace App\Modules\Activities\Data;

/**
 * A kind of timeline entry (DES-0007 "Timeline and tasks"), such as
 * `activities.note` or `pipelines.stage_changed`.
 */
final readonly class TimelineEntryType
{
    /**
     * Registered by Activities, because Contacts does not know Activities.
     */
    public const string CONTACT_POSSIBLE_DUPLICATE = 'contacts.possible_duplicate';

    public const string CONTACTS_MERGED = 'contacts.merged';

    /**
     * @param  string  $key  `<module>.<name>`, stored in `activities.type`
     * @param  string  $icon  An icon key of the frontend icon map
     * @param  bool  $countsAsContact  Whether the entry is a contact with the customer, for first-response time (K7)
     * @param  string|null  $component  The frontend component that shows the entry; null for the plain summary line
     * @param  bool  $isManual  Whether people add it by hand (notes and call logs); only manual entries can be deleted (K17)
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $icon,
        public bool $countsAsContact = false,
        public ?string $component = null,
        public bool $isManual = false,
    ) {}

    /**
     * @return array{key: string, label: string, icon: string, component: string|null}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'icon' => $this->icon, 'component' => $this->component];
    }
}
