<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InsurerResource;
use App\Models\Insurer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class InsurerController extends Controller
{
    /** Liste complète, sans pagination : le nombre d'assureurs reste très faible. */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Insurer::class);

        return InsurerResource::collection(Insurer::query()->orderBy('name')->get());
    }
}