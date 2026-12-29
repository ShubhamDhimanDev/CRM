<?php

namespace App\Modules\Communications\Data;

use App\Modules\Communications\Enums\ChannelType;
use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * A message a module sends to customers (DES-0008 "Templates and merge
 * fields"). Its texts are rows of `message_templates`, one per channel.
 *
 * @template TSubject of Model
 */
final readonly class TemplateDefinition
{
    /**
     * @param  string  $key  snake_case, unique in the install, for example `quote_sent`
     * @param  string  $label  For the template library
     * @param  string  $module  The key of the module that sends it; hidden while that module is off
     * @param  list<ChannelType>  $channels
     * @param  list<string>  $namespaces  The merge fields its texts can use, for example `brand`, `contact`, `quote`
     * @param  class-string<TSubject>  $subject  What it is about
     * @param  Closure(TSubject): array<string, object>  $records  The record of each namespace, from the subject
     * @param  bool  $isMarketing  A follow-up the customer did not ask for: it gets an unsubscribe link and never goes to somebody who unsubscribed. Email only
     * @param  bool  $isInLibrary  False when its texts are written somewhere else, such as in an email sequence
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $module,
        public array $channels,
        public array $namespaces,
        public string $subject,
        private Closure $records,
        public bool $isMarketing = false,
        public bool $isInLibrary = true,
    ) {}

    /**
     * The records that fill the merge fields, by namespace.
     *
     * @return array<string, object>
     *
     * @throws InvalidArgumentException when the template is not about such a record
     */
    public function recordsFor(Model $subject): array
    {
        if (! $subject instanceof $this->subject) {
            throw new InvalidArgumentException("Template [{$this->key}] is about {$this->subject}, not ".$subject::class.'.');
        }

        return ($this->records)($subject);
    }
}
