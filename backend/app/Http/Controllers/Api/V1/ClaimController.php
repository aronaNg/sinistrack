<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Claims\ArchiveClaim;
use App\Actions\Claims\CreateClaim;
use App\Actions\Claims\ReassignClaimManager;
use App\Actions\Claims\UpdateClaim;
use App\Http\Controllers\Controller;
use App\Http\Requests\Claims\ListClaimsRequest;
use App\Http\Requests\Claims\ReassignClaimManagerRequest;
use App\Http\Requests\Claims\StoreClaimRequest;
use App\Http\Requests\Claims\UpdateClaimRequest;
use App\Http\Resources\ClaimResource;
use App\Models\Claim;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class ClaimController extends Controller
{
    public const RELATIONS = [
        'insurer:id,name,code',
        'client:id,client_number,first_name,last_name,phone',
        'vehicle:id,registration_number,brand,model,year',
        'manager:id,first_name,last_name',
    ];

    public function index(ListClaimsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'declaration_date';
        $direction = $filters['direction'] ?? (isset($filters['sort']) ? 'asc' : 'desc');

        $claims = Claim::query()
            ->visibleTo($request->user())
            ->with(self::RELATIONS)
            ->search($filters['search'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $q, array $statuses) => $q->whereIn('status', $statuses))
            ->when($filters['insurer_id'] ?? null, fn (Builder $q, $id) => $q->where('insurer_id', $id))
            ->when($filters['manager_id'] ?? null, fn (Builder $q, $id) => $q->where('manager_id', $id))
            ->when($filters['expert_id'] ?? null, fn (Builder $q, $id) => $q->whereHas(
                'assignments',
                fn (Builder $a) => $a->where('expert_id', $id),
            ))
            ->when($filters['incident_type'] ?? null, fn (Builder $q, string $type) => $q->where('incident_type', $type))
            ->when($filters['severity'] ?? null, fn (Builder $q, string $severity) => $q->where('severity', $severity))
            ->when($request->date('incident_from'), fn (Builder $q, Carbon $date) => $q->where('incident_date', '>=', $date->startOfDay()))
            ->when($request->date('incident_to'), fn (Builder $q, Carbon $date) => $q->where('incident_date', '<=', $date->endOfDay()))
            ->when($request->boolean('overdue'), fn (Builder $q) => $q->overdue())
            ->when(
                $request->boolean('archived'),
                fn (Builder $q) => $q->whereNotNull('archived_at'),
                fn (Builder $q) => $q->whereNull('archived_at'),
            )
            ->orderBy($sort, $direction)
            ->orderBy('id', $direction)
            ->paginate($filters['per_page'] ?? 15);

        return ClaimResource::collection($claims);
    }

    public function store(StoreClaimRequest $request, CreateClaim $action): ClaimResource
    {
        $claim = $action->handle($request->validated(), $request->user());

        return new ClaimResource($claim->load(self::RELATIONS));
    }

    public function show(Claim $claim): ClaimResource
    {
        Gate::authorize('view', $claim);

        return new ClaimResource($claim->load(self::RELATIONS));
    }

    public function update(UpdateClaimRequest $request, Claim $claim, UpdateClaim $action): ClaimResource
    {
        $claim = $action->handle($claim, $request->validated(), $request->user());

        return new ClaimResource($claim->load(self::RELATIONS));
    }

    public function reassign(ReassignClaimManagerRequest $request, Claim $claim, ReassignClaimManager $action): ClaimResource
    {
        $claim = $action->handle($claim, (int) $request->validated('manager_id'), $request->user());

        return new ClaimResource($claim->load(self::RELATIONS));
    }

    public function archive(Request $request, Claim $claim, ArchiveClaim $action): ClaimResource
    {
        Gate::authorize('archive', $claim);

        return new ClaimResource($action->handle($claim, $request->user(), true)->load(self::RELATIONS));
    }

    public function unarchive(Request $request, Claim $claim, ArchiveClaim $action): ClaimResource
    {
        Gate::authorize('archive', $claim);

        return new ClaimResource($action->handle($claim, $request->user(), false)->load(self::RELATIONS));
    }
}
