<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Data\AdminAction;
use App\Modules\Platform\Data\SettingsSection;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List everything you can read or change in the CRM for this person, records and admin panel, with the tool that runs each action. Start here.')]
#[IsReadOnly]
class ListAdminActions extends AdminTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'area' => $schema->string()->description('Only the actions under this heading, for example "Contacts", "Deals", "Tasks and timeline", "Quotes", "Invoices and payments", "Bookings", "Catalogue" or "Settings". Leave out for all.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $area = $request->get('area');
        $areas = [];

        foreach ($this->available->handle($user) as $action) {
            if (! is_string($area) || $area === '' || strcasecmp($action->area, $area) === 0) {
                $areas[$action->area][] = $this->summary($action);
            }
        }

        if ($areas === []) {
            return Response::error('There is nothing here for this person. Leave out the area to see everything.');
        }

        return Response::text($this->json([
            'areas' => $areas,
            'settings_sections' => array_map(fn (SettingsSection $section): array => [
                ...$section->routeParameters(),
                'label' => $section->label,
                'description' => $section->description,
            ], $this->available->sections($user)),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(AdminAction $action): array
    {
        return array_filter([
            'action' => $action->route,
            'tool' => $action->kind->tool(),
            'parameters' => $this->available->parametersOf($action),
            'description' => $action->description,
        ]);
    }
}
