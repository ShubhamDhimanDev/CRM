<?php

namespace App\Modules\Automation\Contracts;

use App\Modules\Automation\Data\StepOffset;
use App\Modules\Automation\Listeners\QueueTriggerEvaluation;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;

/**
 * The triggers, conditions and actions rules are built from (DES-0008
 * "Automation registry", DES-0001 D4).
 *
 * Bound as a singleton by Automation. The module that owns an event or an
 * effect registers it from its service provider's `boot()`, for example
 * `$this->callAfterResolving(AutomationRegistry::class, fn ($registry) => $registry->addTrigger(new QuoteSentTrigger))`;
 * packs and client extensions (ADR-0006) register theirs the same way.
 * Entries live in memory per process.
 *
 * Keys are `<module-key>.<snake_case>` and must start with the key the
 * entry declares as its `module()`, so every trigger, condition and action
 * maps to exactly one module (the one that is checked before it runs).
 * Registering a trigger makes Automation listen to its event; registering
 * a recurring trigger makes `automation:sweep` keep its schedule. Event and
 * recurring triggers share one key space.
 */
final class AutomationRegistry
{
    /**
     * `<module-key>.<snake_case>`; the module key may be `ext-<client-slug>` (ADR-0006).
     */
    public const string KEY_PATTERN = '/^(?:[a-z][a-z0-9]*(?:_[a-z0-9]+)*|ext-[a-z0-9]+(?:-[a-z0-9]+)*)\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    /**
     * The width of the trigger and action columns.
     */
    private const int MAX_KEY_LENGTH = 100;

    /**
     * @var array<string, Trigger>
     */
    private array $triggers = [];

    /**
     * @var array<string, RecurringTrigger>
     */
    private array $recurringTriggers = [];

    /**
     * @var array<string, Condition>
     */
    private array $conditions = [];

    /**
     * @var array<string, Action>
     */
    private array $actions = [];

    /**
     * What the keys of rules with a page of their own start with.
     *
     * @var list<string>
     */
    private array $managedPrefixes = [];

    /**
     * Event classes Automation already listens to.
     *
     * @var array<class-string, true>
     */
    private array $listening = [];

    public function __construct(
        private readonly Dispatcher $events,
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * @throws InvalidArgumentException when a key is malformed or already registered, or the event class does not exist
     */
    public function addTrigger(Trigger ...$triggers): void
    {
        foreach ($triggers as $trigger) {
            $this->assertValid('Trigger', $trigger->key(), $trigger->module(), [...$this->triggers, ...$this->recurringTriggers]);

            $event = $trigger->event();

            if (! class_exists($event) && ! interface_exists($event)) {
                throw new InvalidArgumentException("Trigger [{$trigger->key()}] listens to [{$event}], which does not exist.");
            }

            $this->triggers[$trigger->key()] = $trigger;

            if (! isset($this->listening[$event])) {
                $this->events->listen($event, fn (object $fired) => app(QueueTriggerEvaluation::class)->handle($fired, $event));
                $this->listening[$event] = true;
            }
        }
    }

    /**
     * @throws InvalidArgumentException when a key is malformed or already registered
     */
    public function addRecurringTrigger(RecurringTrigger ...$triggers): void
    {
        foreach ($triggers as $trigger) {
            $this->assertValid('Trigger', $trigger->key(), $trigger->module(), [...$this->triggers, ...$this->recurringTriggers]);

            $this->recurringTriggers[$trigger->key()] = $trigger;
        }
    }

    /**
     * @throws InvalidArgumentException when a key is malformed or already registered
     */
    public function addCondition(Condition ...$conditions): void
    {
        foreach ($conditions as $condition) {
            $this->assertValid('Condition', $condition->key(), $condition->module(), $this->conditions);

            $this->conditions[$condition->key()] = $condition;
        }
    }

    /**
     * @throws InvalidArgumentException when a key is malformed or already registered
     */
    public function addAction(Action ...$actions): void
    {
        foreach ($actions as $action) {
            $this->assertValid('Action', $action->key(), $action->module(), $this->actions);

            $this->actions[$action->key()] = $action;
        }
    }

    /**
     * Rules whose key starts with the prefix are written from a page of the
     * module, such as email sequences (DES-0025). The rules page leaves them
     * out, so the two never disagree.
     */
    public function manageRules(string $prefix): void
    {
        $this->managedPrefixes[] = $prefix;
    }

    /**
     * Whether the rule is written from a page of its module.
     */
    public function isManaged(AutomationRule $rule): bool
    {
        return array_any($this->managedPrefixes, fn (string $prefix): bool => str_starts_with($rule->key, $prefix));
    }

    public function trigger(string $key): ?Trigger
    {
        return $this->triggers[$key] ?? null;
    }

    public function recurringTrigger(string $key): ?RecurringTrigger
    {
        return $this->recurringTriggers[$key] ?? null;
    }

    /**
     * Whether the key names a registered event or recurring trigger.
     */
    public function hasTrigger(string $key): bool
    {
        return isset($this->triggers[$key]) || isset($this->recurringTriggers[$key]);
    }

    /**
     * The module of a registered event or recurring trigger, or null.
     */
    public function triggerModule(string $key): ?string
    {
        return ($this->triggers[$key] ?? $this->recurringTriggers[$key] ?? null)?->module();
    }

    /**
     * The anchors a timed step of the trigger may be relative to: always
     * `trigger` (when it fired), plus the anchors an event trigger declares.
     *
     * @return list<string>
     */
    public function anchorsOf(string $key): array
    {
        return [StepOffset::TRIGGER_ANCHOR, ...($this->trigger($key)?->anchors() ?? [])];
    }

    public function condition(string $key): ?Condition
    {
        return $this->conditions[$key] ?? null;
    }

    public function action(string $key): ?Action
    {
        return $this->actions[$key] ?? null;
    }

    /**
     * @return array<string, Trigger>
     */
    public function triggers(): array
    {
        return $this->triggers;
    }

    /**
     * @return array<string, RecurringTrigger>
     */
    public function recurringTriggers(): array
    {
        return $this->recurringTriggers;
    }

    /**
     * @return array<string, Condition>
     */
    public function conditions(): array
    {
        return $this->conditions;
    }

    /**
     * @return array<string, Action>
     */
    public function actions(): array
    {
        return $this->actions;
    }

    /**
     * The triggers that listen to exactly this event class or interface. An
     * event is heard once as itself and once for each interface it has, so
     * each trigger still fires once.
     *
     * @param  class-string  $event
     * @return list<Trigger>
     */
    public function triggersOf(string $event): array
    {
        return array_values(array_filter(
            $this->triggers,
            fn (Trigger $trigger): bool => $trigger->event() === $event,
        ));
    }

    /**
     * Why a step of the rule cannot run because of modules, or null when it
     * can: the rule's own module, its trigger's, each condition's and the
     * step action's module must be registered and enabled (ADR-0009
     * section 5). Uses the conditions given (a snapshot), else the rule's.
     *
     * @param  list<array{condition: string, params: array<string, mixed>}>|null  $conditions
     */
    public function unavailableModuleReason(AutomationRule $rule, string $actionKey, ?array $conditions = null): ?string
    {
        $involved = [['Rule', $rule->key, $rule->module()]];

        $involved[] = ['Trigger', $rule->trigger, $this->triggerModule($rule->trigger)];

        foreach ($conditions ?? $rule->conditions ?? [] as $condition) {
            $involved[] = ['Condition', $condition['condition'], $this->condition($condition['condition'])?->module()];
        }

        $involved[] = ['Action', $actionKey, $this->action($actionKey)?->module()];

        foreach ($involved as [$kind, $key, $module]) {
            if ($module === null) {
                return "{$kind} [{$key}] is not registered.";
            }

            if (! $this->modules->isEnabled($module)) {
                return "{$kind} [{$key}] belongs to module [{$module}], which is disabled.";
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $registered
     *
     * @throws InvalidArgumentException
     */
    private function assertValid(string $kind, string $key, string $module, array $registered): void
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1 || mb_strlen($key) > self::MAX_KEY_LENGTH) {
            throw new InvalidArgumentException("{$kind} key [{$key}] must be `<module-key>.<snake_case>`, at most ".self::MAX_KEY_LENGTH.' characters.');
        }

        if (! str_starts_with($key, $module.'.')) {
            throw new InvalidArgumentException("{$kind} key [{$key}] must start with its module key [{$module}].");
        }

        if (array_key_exists($key, $registered)) {
            throw new InvalidArgumentException("{$kind} [{$key}] is already registered.");
        }
    }
}
