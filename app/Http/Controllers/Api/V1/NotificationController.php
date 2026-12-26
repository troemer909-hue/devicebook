<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\PreferencesRequest;
use App\Models\UserNotification;
use App\Notifications\Center\NotificationCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Eigene Benachrichtigungen (DB-088): jede Abfrage ist an die Benutzerkennung des Aufrufers gebunden, fremde Einträge sind nicht auffindbar. */
class NotificationController extends Controller
{
    public function index(Request $request, NotificationCenter $center): JsonResponse
    {
        $r = $center->list($request->user(), $request->boolean('unread'), (int) $request->query('limit', 50));

        return response()->json(['data' => $r['items']->map(fn ($n) => $this->item($n, $center))->values(), 'meta' => ['unread' => $r['unread']]]);
    }

    /** Markiert eigene Benachrichtigungen als gelesen; eine fremde oder unbekannte Kennung ergibt 404 und ändert nichts. */
    public function read(Request $request, NotificationCenter $center): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['uuid']])['ids'];
        $items = $center->findMany($request->user(), $ids);
        if ($items->count() !== count(array_unique($ids))) {
            abort(404);
        }

        return response()->json(['data' => $items->map(fn ($n) => $this->item($center->markRead($n), $center))->values()]);
    }

    public function readAll(Request $request, NotificationCenter $center): JsonResponse
    {
        return response()->json(['data' => ['marked' => $center->markAllRead($request->user())], 'message' => __('notifications.read_all_done')]);
    }

    public function preferences(Request $request, NotificationCenter $center): JsonResponse
    {
        return response()->json(['data' => $center->preferences($request->user())]);
    }

    public function savePreferences(PreferencesRequest $request, NotificationCenter $center): JsonResponse
    {
        $center->savePreferences($request->user(), $request->validated('preferences'));

        return response()->json(['data' => $center->preferences($request->user())]);
    }

    /** @return array<string, mixed> */
    private function item(UserNotification $n, NotificationCenter $center): array
    {
        return ['id' => $n->id, 'event' => $n->event, 'category' => $n->category, 'text' => $center->text($n->event, $n->params ?? []), 'params' => $n->params, 'link' => $n->link, 'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String()];
    }
}
