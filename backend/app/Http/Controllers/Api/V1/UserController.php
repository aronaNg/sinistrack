<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Users\CreateUser;
use App\Actions\Users\SetUserActiveStatus;
use App\Actions\Users\UpdateUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\ListUsersRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $search = $filters['search'] ?? null;

        $users = User::query()
            ->with('expert')
            ->when($search, function (Builder $query) use ($search) {
                $term = '%'.addcslashes($search, '%_\\').'%';

                $query->where(fn (Builder $w) => $w
                    ->where('last_name', 'like', $term)
                    ->orWhere('first_name', 'like', $term)
                    ->orWhere('email', 'like', $term));
            })
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->when(
                array_key_exists('is_active', $filters),
                fn (Builder $query) => $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN)),
            )
            ->orderBy($filters['sort'] ?? 'last_name', $filters['direction'] ?? 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 15);

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request, CreateUser $action): UserResource
    {
        return new UserResource($action->handle($request->validated()));
    }

    public function update(UpdateUserRequest $request, User $user, UpdateUser $action): UserResource
    {
        return new UserResource($action->handle($user, $request->validated())->load('expert'));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user, SetUserActiveStatus $action): UserResource
    {
        return new UserResource($action->handle($user, $request->boolean('is_active'))->load('expert'));
    }
}
