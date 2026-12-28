<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Models\User;
use App\Modules\Assistant\Contracts\AdminActionRegistry;
use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Assistant\Data\PanelResult;
use App\Modules\Assistant\Enums\ActionKind;
use App\Modules\Assistant\Mcp\AdminPanel;
use App\Modules\Assistant\Queries\AvailableActions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * What the tools that work on one action share.
 */
abstract class AdminTool extends Tool
{
    public function __construct(
        protected readonly AdminActionRegistry $actions,
        protected readonly AvailableActions $available,
        protected readonly AdminPanel $panel,
    ) {}

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->description('The action name, from list-admin-actions.')->required(),
            'parameters' => $schema->object()->description('What the action works on, by name, for example {"contact": 5}. Leave out when it needs none.'),
        ];
    }

    /**
     * Runs the action when it is of the kind this tool is for.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, UploadedFile>  $files
     * @param  list<string>  $only
     */
    protected function runAs(ActionKind $kind, Request $request, array $fields = [], array $files = [], array $only = []): PanelResult
    {
        $action = $this->action($request);

        if ($action === null) {
            return $this->unknownAction();
        }

        $parameters = $this->map($request, 'parameters');
        $actual = $this->available->kindOf($action, $parameters);

        if ($actual !== $kind) {
            return PanelResult::failure("Use the tool {$actual->tool()} for this action.");
        }

        return $this->panel->run($this->user($request), $action, $parameters, $fields, $files, $only);
    }

    protected function action(Request $request): ?AdminAction
    {
        $name = $request->get('action');

        return is_string($name) ? $this->actions->get($name) : null;
    }

    protected function unknownAction(): PanelResult
    {
        return PanelResult::failure('There is no such action. Call list-admin-actions for the names.');
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * An argument that is a JSON object.
     *
     * @return array<string, mixed>
     */
    protected function map(Request $request, string $name): array
    {
        $value = $request->get($name);

        return is_array($value) ? $value : [];
    }

    protected function respond(PanelResult $result): Response
    {
        if ($result->isSuccessful) {
            return Response::text($result->data === [] ? $result->message : $this->json($result->data));
        }

        return Response::error($result->data === [] ? $result->message : $result->message."\n".$this->json($result->data));
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    protected function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
