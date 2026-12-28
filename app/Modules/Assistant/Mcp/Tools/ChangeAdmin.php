<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Enums\ActionKind;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Add or change something in the admin panel, such as a settings section, a pipeline stage or a custom field.')]
#[IsDestructive(false)]
class ChangeAdmin extends AdminTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            ...parent::schema($schema),
            'fields' => $schema->object()->description('The values to save, by field name, as describe-admin-action shows them.'),
        ];
    }

    public function handle(Request $request): Response
    {
        return $this->respond($this->runAs(ActionKind::Change, $request, $this->map($request, 'fields')));
    }
}
