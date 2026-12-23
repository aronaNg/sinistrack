<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Expertise\AssignExpert;
use App\Actions\Expertise\CancelAssignment;
use App\Actions\Expertise\StartExpertise;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expertise\CancelAssignmentRequest;
use App\Http\Requests\Expertise\StoreAssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\Claim;
use App\Models\Expert;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AssignmentController extends Controller
{
    private const RELATIONS = ['expert.user:id,first_name,last_name', 'assigner:id,first_name,last_name'];

    /** Historique des affectations ; un expert ne voit que les siennes. */
    public function index(Request $request, Claim $claim): AnonymousResourceCollection
    {
        Gate::authorize('view', $claim);

        $user = $request->user();

        $assignments = $claim->assignments()
            ->with(self::RELATIONS)
            ->when(
                $user->hasRole(UserRole::Expert),
                fn (Builder $q) => $q->where('expert_id', $user->expert?->id),
            )
            ->oldest('id')
            ->get();

        return AssignmentResource::collection($assignments);
    }

    public function store(StoreAssignmentRequest $request, Claim $claim, AssignExpert $action): AssignmentResource
    {
        $assignment = $action->handle(
            $claim,
            Expert::findOrFail($request->validated('expert_id')),
            $request->date('scheduled_at'),
            $request->validated('notes'),
            $request->user(),
        );

        return new AssignmentResource($assignment->load(self::RELATIONS));
    }

    public function cancel(CancelAssignmentRequest $request, Assignment $assignment, CancelAssignment $action): AssignmentResource
    {
        $assignment = $action->handle($assignment, $request->user(), $request->validated('reason'));

        return new AssignmentResource($assignment->load(self::RELATIONS));
    }

    public function start(Request $request, Assignment $assignment, StartExpertise $action): AssignmentResource
    {
        Gate::authorize('start', $assignment);

        return new AssignmentResource($action->handle($assignment, $request->user())->load(self::RELATIONS));
    }
}
