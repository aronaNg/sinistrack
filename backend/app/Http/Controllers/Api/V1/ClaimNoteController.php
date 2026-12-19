<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Claims\AddClaimNote;
use App\Http\Controllers\Controller;
use App\Http\Requests\Claims\StoreClaimNoteRequest;
use App\Http\Resources\ClaimNoteResource;
use App\Models\Claim;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ClaimNoteController extends Controller
{
    /** Chronologique. Les notes internes sont réservées au staff. */
    public function index(Request $request, Claim $claim): AnonymousResourceCollection
    {
        Gate::authorize('view', $claim);

        $notes = $claim->notes()
            ->with('author:id,first_name,last_name,role')
            ->when(
                ! $request->user()->can('viewInternalNotes', $claim),
                fn (Builder $query) => $query->where('is_internal', false),
            )
            ->oldest('id')
            ->get();

        return ClaimNoteResource::collection($notes);
    }

    public function store(StoreClaimNoteRequest $request, Claim $claim, AddClaimNote $action): ClaimNoteResource
    {
        $note = $action->handle(
            $claim,
            $request->user(),
            $request->validated('content'),
            $request->boolean('is_internal', true),
        );

        return new ClaimNoteResource($note->load('author:id,first_name,last_name,role'));
    }
}
