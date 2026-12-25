<?php

namespace App\Modules\Leads\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Leads\Actions\SaveServiceArea;
use App\Modules\Leads\Actions\ServiceAreaRules;
use App\Modules\Leads\Actions\SetServiceAreaArchived;
use App\Modules\Leads\Http\Requests\ServiceAreaRequest;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Leads\Models\ServiceAreaLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The service areas admin page (DES-0007 "Leads", #6, TASK-0077). The page
 * counts what each area covers; the edit dialog loads the places of one,
 * which can be thousands. Routes require `leads.service_area.update`.
 */
class ServiceAreaController extends Controller
{
    public function index(): Response
    {
        $postcodes = $this->counts('postcode');
        $localities = $this->counts('locality_normalized');

        return Inertia::render('leads/admin/service-areas', [
            'areas' => ServiceArea::query()->orderBy('name')->orderBy('id')->get()->map(fn (ServiceArea $area): array => [
                'id' => $area->id,
                'name' => $area->name,
                'postcodes' => (int) ($postcodes[$area->id] ?? 0),
                'localities' => (int) ($localities[$area->id] ?? 0),
                'isArchived' => $area->archived_at !== null,
            ])->values()->all(),
        ]);
    }

    /**
     * What one area covers, as the form takes it.
     */
    public function show(ServiceArea $area): JsonResponse
    {
        return response()->json([
            'postcodes' => ServiceAreaRules::asRanges($this->values($area, 'postcode')),
            'localities' => $this->values($area, 'locality_normalized'),
        ]);
    }

    public function store(ServiceAreaRequest $request, SaveServiceArea $saveServiceArea): RedirectResponse
    {
        $area = $saveServiceArea->handle($this->actor($request), null, $request->string('name')->toString(), $request->postcodes(), $request->localities());

        return $this->saved(__(':area added.', ['area' => $area->name]));
    }

    public function update(ServiceAreaRequest $request, ServiceArea $area, SaveServiceArea $saveServiceArea): RedirectResponse
    {
        $area = $saveServiceArea->handle($this->actor($request), $area, $request->string('name')->toString(), $request->postcodes(), $request->localities());

        return $this->saved(__(':area saved.', ['area' => $area->name]));
    }

    public function archive(Request $request, ServiceArea $area, SetServiceAreaArchived $setServiceAreaArchived): RedirectResponse
    {
        $setServiceAreaArchived->handle($this->actor($request), $area, true);

        return $this->saved(__(':area archived.', ['area' => $area->name]));
    }

    public function unarchive(Request $request, ServiceArea $area, SetServiceAreaArchived $setServiceAreaArchived): RedirectResponse
    {
        $setServiceAreaArchived->handle($this->actor($request), $area, false);

        return $this->saved(__(':area restored.', ['area' => $area->name]));
    }

    /**
     * @param  'postcode'|'locality_normalized'  $column
     * @return Collection<array-key, mixed>
     */
    private function counts(string $column): Collection
    {
        return ServiceAreaLocation::query()
            ->whereNotNull($column)
            ->groupBy('service_area_id')
            ->pluck(DB::raw('count(*)'), 'service_area_id');
    }

    /**
     * @param  'postcode'|'locality_normalized'  $column
     * @return list<string>
     */
    private function values(ServiceArea $area, string $column): array
    {
        $values = [];

        foreach ($area->locations()->whereNotNull($column)->orderBy($column)->pluck($column) as $value) {
            $values[] = (string) $value;
        }

        return $values;
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('leads.service-areas.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
