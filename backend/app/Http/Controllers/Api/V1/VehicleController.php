<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Vehicles\CreateVehicle;
use App\Actions\Vehicles\DeleteVehicle;
use App\Actions\Vehicles\UpdateVehicle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\ListVehiclesRequest;
use App\Http\Requests\Vehicles\StoreVehicleRequest;
use App\Http\Requests\Vehicles\UpdateVehicleRequest;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class VehicleController extends Controller
{
    public function index(ListVehiclesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $vehicles = Vehicle::query()
            ->with('client:id,client_number,first_name,last_name')
            ->search($filters['search'] ?? null)
            ->when($filters['client_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('client_id', $id))
            ->when($filters['brand'] ?? null, fn (Builder $query, string $brand) => $query->where('brand', $brand))
            ->orderBy($filters['sort'] ?? 'registration_number', $filters['direction'] ?? 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 15);

        return VehicleResource::collection($vehicles);
    }

    public function store(StoreVehicleRequest $request, CreateVehicle $action): VehicleResource
    {
        return new VehicleResource($action->handle($request->validated())->load('client'));
    }

    public function show(Vehicle $vehicle): VehicleResource
    {
        Gate::authorize('view', $vehicle);

        return new VehicleResource($vehicle->load('client'));
    }

    public function update(UpdateVehicleRequest $request, Vehicle $vehicle, UpdateVehicle $action): VehicleResource
    {
        return new VehicleResource($action->handle($vehicle, $request->validated())->load('client'));
    }

    public function destroy(Vehicle $vehicle, DeleteVehicle $action): Response
    {
        Gate::authorize('delete', $vehicle);

        $action->handle($vehicle);

        return response()->noContent();
    }
}
