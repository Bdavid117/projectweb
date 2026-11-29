<?php

namespace App\Http\Controllers;

use App\Support\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Avisos del usuario para el menú de la campana; se pide bajo demanda desde el topbar. */
    public function __invoke(Request $request): JsonResponse
    {
        return $this->payload($request);
    }

    /** Al abrir la campana: los avisos que está viendo quedan leídos y el contador se descarta (#47). */
    public function markRead(Request $request): JsonResponse
    {
        Notifications::markAllRead($request->user());

        return $this->payload($request);
    }

    private function payload(Request $request): JsonResponse
    {
        $items = Notifications::for($request->user());

        return response()->json([
            'count' => Notifications::unread($items),
            'html' => view('components.notification-list', ['items' => $items])->render(),
        ]);
    }
}
