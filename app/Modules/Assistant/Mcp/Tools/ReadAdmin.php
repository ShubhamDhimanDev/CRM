<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Data\PanelResult;
use App\Modules\Assistant\Enums\ActionKind;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read from the CRM: a list such as contacts, deals, tasks or invoices, one record, the calendar, the dashboard, or a page of the admin panel. Changes nothing.')]
#[IsReadOnly]
class ReadAdmin extends AdminTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            ...parent::schema($schema),
            'fields' => $schema->object()->description('Filters and the page of a list, as describe-admin-action shows them.'),
            'only' => $schema->array()->items($schema->string())->description('Return only these parts of the answer, for example ["rows"] of a list or ["values"] of a settings section, to leave out long lists of options.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $only = array_values(array_filter($this->map($request, 'only'), is_string(...)));
        $result = $this->runAs(ActionKind::Read, $request, $this->map($request, 'fields'), only: $only);

        if (! $result->isSuccessful || $only === []) {
            return $this->respond($result);
        }

        $data = array_intersect_key($result->data, array_flip($only));

        return $this->respond($data === []
            ? PanelResult::failure('There are no such parts. This answer has: '.implode(', ', array_keys($result->data)).'.')
            : PanelResult::success($result->message, $data));
    }
}
