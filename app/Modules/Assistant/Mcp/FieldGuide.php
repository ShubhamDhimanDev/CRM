<?php

namespace App\Modules\Assistant\Mcp;

use App\Models\User;
use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Data\PanelResult;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use BackedEnum;
use Illuminate\Contracts\Container\Container;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Stringable;

/**
 * Says which fields an action takes, read from the validation rules of
 * its Form Request, so that it never differs from what the panel accepts.
 */
class FieldGuide
{
    public function __construct(
        private readonly AdminPanel $panel,
        private readonly SettingsSectionRegistry $sections,
        private readonly Container $container,
    ) {}

    /**
     * The fields by name. Rules may depend on the record and on what is
     * entered, such as the type of a custom field, so both can be given.
     *
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $fields
     */
    public function handle(User $user, AdminAction $action, array $parameters, array $fields): PanelResult
    {
        return $this->panel->send($user, $action, $parameters, [...$this->sectionFields($action, $parameters), ...$fields], [], function (Request $request, Route $route) use ($action): JsonResponse {
            $class = $this->formRequestOf($route);

            $fields = $class === null ? [] : array_map($this->describe(...), $this->rulesOf($class, $request));

            foreach ($action->fields as $name => $note) {
                $fields[$name] = implode('; ', array_filter([$fields[$name] ?? null, $note]));
            }

            return new JsonResponse($fields);
        });
    }

    /**
     * A settings section only has rules for the fields that are sent.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, null>
     */
    private function sectionFields(AdminAction $action, array $parameters): array
    {
        if ($action->route !== 'admin.settings.update') {
            return [];
        }

        $section = $this->sections->findBySlugs((string) ($parameters['module'] ?? ''), (string) ($parameters['section'] ?? ''));

        return array_fill_keys($section?->editableFields() ?? [], null);
    }

    /**
     * @return class-string<FormRequest>|null
     */
    private function formRequestOf(Route $route): ?string
    {
        [$controller, $method] = [$route->getControllerClass(), $route->getActionMethod()];

        if ($controller === null || ! method_exists($controller, $method)) {
            return null;
        }

        foreach ((new ReflectionMethod($controller, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                return $type->getName();
            }
        }

        return null;
    }

    /**
     * @param  class-string<FormRequest>  $class
     * @return array<string, mixed>
     */
    private function rulesOf(string $class, Request $request): array
    {
        $form = $class::createFrom($request, new $class);
        $form->setContainer($this->container);

        if (! method_exists($form, 'rules')) {
            return [];
        }

        $rules = $this->container->call([$form, 'rules']);

        return is_array($rules) ? $rules : [];
    }

    private function describe(mixed $rules): string
    {
        $rules = is_string($rules) ? explode('|', $rules) : (is_array($rules) ? $rules : [$rules]);

        return implode('; ', array_filter(array_map($this->describeRule(...), $rules)));
    }

    private function describeRule(mixed $rule): ?string
    {
        return match (true) {
            $rule instanceof Enum => $this->describeEnum($rule),
            $rule instanceof Exists => 'must exist',
            $rule instanceof Unique => 'must be unique',
            is_string($rule) => $rule === 'bail' ? null : $rule,
            $rule instanceof Stringable => (string) $rule ?: null,
            default => null,
        };
    }

    private function describeEnum(Enum $rule): string
    {
        $type = (new ReflectionProperty($rule, 'type'))->getValue($rule);
        $values = is_string($type) && is_subclass_of($type, BackedEnum::class) ? array_column($type::cases(), 'value') : [];

        return 'one of: '.implode(', ', $values);
    }
}
