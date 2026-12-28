<?php

namespace App\Modules\Scheduling\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Scheduling\Actions\SaveVehicle;
use App\Modules\Scheduling\Http\Requests\VehicleRequest;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The vehicles admin page (DES-0022 "Dispatch"). Routes require
 * `scheduling.technician.update`.
 */
class VehicleController extends Controller
{
    public function index(): Response
    {
        $technicians = Technician::query()->whereNotNull('vehicle_id')->with('user:id,name')->orderBy('position')->get()->groupBy('vehicle_id');

        return Inertia::render('scheduling/admin/vehicles', [
            'vehicles' => Vehicle::query()->orderByDesc('is_active')->orderBy('name')->get()->map(fn (Vehicle $vehicle): array => [
                'id' => $vehicle->id,
                'name' => $vehicle->name,
                'registration' => $vehicle->registration,
                'isActive' => $vehicle->is_active,
                'technicians' => ($technicians->get($vehicle->id) ?? collect())->map(fn (Technician $technician): string => $technician->user->name)->values()->all(),
            ])->all(),
        ]);
    }

    public function store(VehicleRequest $request, SaveVehicle $saveVehicle): RedirectResponse
    {
        return $this->saved($saveVehicle->handle(null, $request->string('name')->trim()->toString(), $request->registration(), $request->boolean('is_active')));
    }

    public function update(VehicleRequest $request, Vehicle $vehicle, SaveVehicle $saveVehicle): RedirectResponse
    {
        return $this->saved($saveVehicle->handle($vehicle, $request->string('name')->trim()->toString(), $request->registration(), $request->boolean('is_active')));
    }

    private function saved(Vehicle $vehicle): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name saved.', ['name' => $vehicle->name])]);

        return to_route('scheduling.vehicles.index');
    }
}
