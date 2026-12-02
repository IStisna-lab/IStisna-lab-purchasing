<?php

namespace App\Http\Controllers;

use App\Models\OrderNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(): JsonResponse
    {
        $userId = (string) Auth::id();

        $base = OrderNotification::query()->where('user_id', $userId);
        $unreadCount = (clone $base)->unread()->count();
        $items = (clone $base)->orderByDesc('id')->limit(20)->get();

        return response()->json([
            'unread_count' => $unreadCount,
            'latest_id' => $items->first()?->id,
            'items' => $items->map(fn (OrderNotification $notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title,
                'message' => $notification->message,
                'url' => $notification->url ?: '/order',
                'actor_name' => $notification->actor_name,
                'is_read' => $notification->read_at !== null,
                'created_at_human' => $notification->created_at?->locale('id')->diffForHumans() ?? '-',
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function markAsRead($id): JsonResponse
    {
        $userId = (string) Auth::id();

        OrderNotification::query()
            ->where('id', $id)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $unreadCount = OrderNotification::query()
            ->where('user_id', $userId)
            ->unread()
            ->count();

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markAllAsRead(): JsonResponse
    {
        OrderNotification::query()
            ->where('user_id', (string) Auth::id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }
}
