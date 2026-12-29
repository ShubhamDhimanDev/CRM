<?php

namespace App\Modules\Communications\Contracts;

use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Platform\Contracts\ModuleRegistry;
use InvalidArgumentException;

/**
 * The messages every module sends to customers (DES-0008 "Templates and
 * merge fields"). Bound as a singleton by Communications; a module registers
 * its definitions from its service provider's `boot()` with
 * `callAfterResolving`, and a pack brings the first texts.
 */
final class TemplateRegistry
{
    /**
     * The length of `message_templates.key`.
     */
    private const int KEY_MAX = 64;

    /**
     * @var array<string, TemplateDefinition<*>>
     */
    private array $templates = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @param  TemplateDefinition<*>  ...$templates
     *
     * @throws InvalidArgumentException when a key is malformed or taken, a template has no channel, or a follow-up has another than email
     */
    public function register(TemplateDefinition ...$templates): void
    {
        foreach ($templates as $template) {
            if (preg_match('/^[a-z][a-z0-9_]*$/D', $template->key) !== 1 || strlen($template->key) > self::KEY_MAX) {
                throw new InvalidArgumentException("Template key [{$template->key}] must be snake_case, at most ".self::KEY_MAX.' characters.');
            }

            if (isset($this->templates[$template->key])) {
                throw new InvalidArgumentException("Template [{$template->key}] is already registered.");
            }

            if ($template->channels === []) {
                throw new InvalidArgumentException("Template [{$template->key}] needs a channel.");
            }

            // An SMS has no unsubscribe link yet.
            if ($template->isMarketing && $template->channels !== [ChannelType::Email]) {
                throw new InvalidArgumentException("Template [{$template->key}] is a follow-up, which goes by email only.");
            }

            $this->templates[$template->key] = $template;
        }
    }

    public function has(string $key): bool
    {
        return isset($this->templates[$key]);
    }

    /**
     * @return TemplateDefinition<*>
     *
     * @throws InvalidArgumentException when no module registered the key
     */
    public function get(string $key): TemplateDefinition
    {
        return $this->templates[$key] ?? throw new InvalidArgumentException("Template [{$key}] is not registered.");
    }

    /**
     * Every registered template, by key.
     *
     * @return array<string, TemplateDefinition<*>>
     */
    public function all(): array
    {
        return $this->templates;
    }

    /**
     * The templates of the modules that are switched on, by key.
     *
     * @return array<string, TemplateDefinition<*>>
     */
    public function available(): array
    {
        return array_filter($this->templates, fn (TemplateDefinition $template): bool => $this->modules->isEnabled($template->module));
    }

    /**
     * Those of them whose text is in the template library, by key.
     *
     * @return array<string, TemplateDefinition<*>>
     */
    public function library(): array
    {
        return array_filter($this->available(), fn (TemplateDefinition $template): bool => $template->isInLibrary);
    }
}
