<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\ListNotificationsRequest;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    /** Les notifications de l'utilisateur connecté, les plus récentes d'abord. */
    public function index(ListNotificationsRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = $request->boolean('unread') ? $user->unreadNotifications() : $user->notifications();

        return NotificationResource::collection($query->paginate($request->validated('per_page') ?? 15))
            ->additional(['unread_count' => $user->unreadNotifications()->count()]);
    }

    /** Une notification d'un autre utilisateur est introuvable (404). */
    public function read(Request $request, string $notification): NotificationResource
    {
        $item = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $item->markAsRead();

        return new NotificationResource($item);
    }

    public function readAll(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
