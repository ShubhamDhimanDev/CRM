<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Enums\ActionKind;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Add or change something in the CRM, such as a contact, a deal, a task, a draft quote, or a setting of the admin panel.')]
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
