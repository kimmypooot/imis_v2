<?php

namespace App\Http\Controllers;

use App\Support\Notifications\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Your notifications (the top-bar bell). Only your own; opening one marks
 * it read and takes you to what it's about. The page loads 30 at a time
 * as you scroll, filtered by kind (`?kind=leave`) and to unread
 * (`?unread=1`) on the server, so older ones are always reachable. Old
 * notifications are deleted by `imis:prune-logs` (System Settings → Log
 * Retention).
 */
class NotificationController extends Controller
{
    private const PER_PAGE = 30;

    public function index(Request $request): Response
    {
        $kind = $request->string('kind')->value();
        $kind = array_key_exists($kind, NotificationPreferences::KINDS) ? $kind : null;
        $unreadOnly = $request->boolean('unread');

        $query = $request->user()->notifications()
            ->when($kind, fn ($query) => $query->where('data->kind', $kind))
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'));

        return Inertia::render('Portal/Notifications', [
            'notifications' => Inertia::scroll(fn () => $query->latest()->simplePaginate(self::PER_PAGE)
                ->through(fn (DatabaseNotification $notification) => $this->presentOne($notification))),
            // Closures: left out when scrolling loads the next page.
            'kinds' => fn () => $this->kindsFor($request),
            'filters' => ['kind' => $kind, 'unread' => $unreadOnly],
            'unread' => fn () => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * The latest few, for the bell's dropdown.
     */
    public function recent(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => $request->user()->unreadNotifications()->count(),
            'notifications' => $request->user()->notifications()->latest()->limit(8)->get()
                ->map(fn (DatabaseNotification $notification) => $this->presentOne($notification)),
        ]);
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = (string) ($notification->data['url'] ?? '/notifications');

        // Only ever an in-app path, never an outside address.
        return redirect(str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : '/notifications');
    }

    /**
     * Marks one read (or unread again) without opening it.
     */
    public function toggleRead(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->read_at === null ? $notification->markAsRead() : $notification->markAsUnread();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('status', 'All notifications marked as read.');
    }

    /**
     * @return array{id: string, kind: string|null, kind_label: string|null, title: string, message: string, read: bool, created_at: string}
     */
    private function presentOne(DatabaseNotification $notification): array
    {
        $kind = $notification->data['kind'] ?? null;

        return [
            'id' => $notification->id,
            'kind' => $kind,
            'kind_label' => $kind ? (NotificationPreferences::KINDS[$kind]['label'] ?? null) : null,
            'title' => $notification->data['title'] ?? 'Notification',
            'message' => $notification->data['message'] ?? '',
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at->toIso8601String(),
        ];
    }

    /**
     * The kinds this person has notifications of, for the filter.
     *
     * @return Collection<int, array{key: string, label: string, count: int}>
     */
    private function kindsFor(Request $request): Collection
    {
        return collect(NotificationPreferences::KINDS)
            ->map(fn (array $kind, string $key) => [
                'key' => $key,
                'label' => $kind['label'],
                'count' => $request->user()->notifications()->where('data->kind', $key)->count(),
            ])
            ->filter(fn (array $kind) => $kind['count'] > 0)
            ->values();
    }
}
