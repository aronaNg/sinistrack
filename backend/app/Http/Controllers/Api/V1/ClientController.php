<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Clients\CreateClient;
use App\Actions\Clients\DeleteClient;
use App\Actions\Clients\UpdateClient;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\ListClientsRequest;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ClientController extends Controller
{
    public function index(ListClientsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $clients = Client::query()
            ->withCount('vehicles')
            ->search($filters['search'] ?? null)
            ->when($filters['city'] ?? null, fn (Builder $query, string $city) => $query->where('city', $city))
            ->orderBy($filters['sort'] ?? 'last_name', $filters['direction'] ?? 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 15);

        return ClientResource::collection($clients);
    }

    public function store(StoreClientRequest $request, CreateClient $action): ClientResource
    {
        return new ClientResource($action->handle($request->validated()));
    }

    public function show(Client $client): ClientResource
    {
        Gate::authorize('view', $client);

        return new ClientResource($client->load('vehicles')->loadCount('vehicles'));
    }

    public function update(UpdateClientRequest $request, Client $client, UpdateClient $action): ClientResource
    {
        return new ClientResource($action->handle($client, $request->validated())->loadCount('vehicles'));
    }

    public function destroy(Client $client, DeleteClient $action): Response
    {
        Gate::authorize('delete', $client);

        $action->handle($client);

        return response()->noContent();
    }
}
