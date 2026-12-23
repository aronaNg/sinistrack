<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expertise\ListExpertsRequest;
use App\Http\Resources\ExpertResource;
use App\Models\Expert;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExpertController extends Controller
{
    public function index(ListExpertsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'last_name';
        $direction = $filters['direction'] ?? 'asc';

        $experts = Expert::query()
            ->with('user:id,first_name,last_name,email,is_active')
            ->withCount(['assignments as active_assignments_count' => fn (Builder $q) => $q->whereIn('status', [
                AssignmentStatus::Planned->value,
                AssignmentStatus::InProgress->value,
            ])])
            ->search($filters['search'] ?? null)
            ->when($request->filled('is_available'), fn (Builder $q) => $q->where('is_available', $request->boolean('is_available')))
            ->when($filters['specialization'] ?? null, fn (Builder $q, string $specialization) => $q->where('specialization', $specialization))
            ->when(
                $sort === 'last_name',
                fn (Builder $q) => $q->orderBy(
                    User::query()->select('last_name')->whereColumn('users.id', 'experts.user_id'),
                    $direction,
                ),
                fn (Builder $q) => $q->orderBy($sort, $direction),
            )
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 15);

        return ExpertResource::collection($experts);
    }
}
