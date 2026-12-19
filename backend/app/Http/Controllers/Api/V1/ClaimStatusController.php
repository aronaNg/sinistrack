<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Claims\TransitionClaim;
use App\Enums\ClaimStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Claims\ChangeClaimStatusRequest;
use App\Http\Resources\ClaimResource;
use App\Http\Resources\ClaimStatusHistoryResource;
use App\Models\Claim;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ClaimStatusController extends Controller
{
    public function update(ChangeClaimStatusRequest $request, Claim $claim, TransitionClaim $action): ClaimResource
    {
        $claim = $action->handle(
            $claim,
            ClaimStatus::from($request->validated('status')),
            $request->user(),
            $request->validated('reason'),
        );

        return new ClaimResource($claim->load(ClaimController::RELATIONS));
    }

    /** Historique chronologique (le plus ancien d'abord). */
    public function history(Claim $claim): AnonymousResourceCollection
    {
        Gate::authorize('viewHistory', $claim);

        return ClaimStatusHistoryResource::collection(
            $claim->statusHistories()->with('author:id,first_name,last_name')->oldest('id')->get(),
        );
    }
}
