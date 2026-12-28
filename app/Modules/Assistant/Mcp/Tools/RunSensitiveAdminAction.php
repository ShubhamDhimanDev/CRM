<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Data\PanelResult;
use App\Modules\Assistant\Enums\ActionKind;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Run an action that affects access, money, keys or what customers receive, or that cannot simply be undone, such as sending an invoice, booking a job or deleting a contact. First tell the person exactly what will happen and to which record, and wait for their yes.')]
#[IsDestructive]
class RunSensitiveAdminAction extends AdminTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            ...parent::schema($schema),
            'fields' => $schema->object()->description('The values to save, by field name, as describe-admin-action shows them.'),
            'confirmed' => $schema->boolean()->description('True only after the person said yes to exactly this action.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        if ($request->get('confirmed') !== true) {
            return $this->respond(PanelResult::failure('Nothing was done. Tell the person what this will do, and call again once they agreed.'));
        }

        return $this->respond($this->runAs(ActionKind::Sensitive, $request, $this->map($request, 'fields')));
    }
}
