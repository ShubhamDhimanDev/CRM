<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Contracts\AdminActionRegistry;
use App\Modules\Assistant\Mcp\AdminPanel;
use App\Modules\Assistant\Mcp\FieldGuide;
use App\Modules\Assistant\Queries\AvailableActions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Show the fields an admin action takes, as validation rules. Changes nothing. Call it before the first change of each kind.')]
#[IsReadOnly]
class DescribeAdminAction extends AdminTool
{
    public function __construct(
        AdminActionRegistry $actions,
        AvailableActions $available,
        AdminPanel $panel,
        private readonly FieldGuide $fieldGuide,
    ) {
        parent::__construct($actions, $available, $panel);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...parent::schema($schema),
            'fields' => $schema->object()->description('Choices that decide which other fields there are, for example {"type": "select"} for a custom field or {"provider": "stripe"} for a connection.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $action = $this->action($request);

        if ($action === null) {
            return $this->respond($this->unknownAction());
        }

        $parameters = $this->map($request, 'parameters');
        $guide = $this->fieldGuide->handle($this->user($request), $action, $parameters, $this->map($request, 'fields'));

        if (! $guide->isSuccessful) {
            return $this->respond($guide);
        }

        return Response::text($this->json([
            'action' => $action->route,
            'tool' => $this->available->kindOf($action, $parameters)->tool(),
            'description' => $action->description,
            'parameters' => $this->available->parametersOf($action),
            'fields' => $guide->data === [] ? 'none' : $guide->data,
        ]));
    }
}
