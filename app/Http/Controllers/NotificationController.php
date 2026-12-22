<?php

namespace App\Http\Controllers;

use App\Services\Notifications\NotificationCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationCenter $center): View
    {
        $user = $request->user();
        $notifications = $center->visibleQuery($user)->latest()->paginate(25);
        $categories = [];
        $links = [];

        foreach ($notifications as $notification) {
            $category = $center->categoryFor(is_array($notification->data) ? $notification->data : []);
            $categories[$notification->id] = $category;
            $links[$notification->id] = $this->linkForCategory($category);
        }

        return view('notifications.index', [
            'user' => $user,
            'notifications' => $notifications,
            'categories' => $categories,
            'links' => $links,
            'unreadCount' => $center->unreadCount($user),
        ]);
    }

    public function markRead(Request $request, string $notification, NotificationCenter $center): RedirectResponse
    {
        $record = $center->visibleQuery($request->user())->whereKey($notification)->firstOrFail();

        if ($record->read_at === null) {
            $record->markAsRead();
        }

        return redirect()->route('notifications.index')->with('status', 'Notification marked as read.');
    }

    public function markAllRead(Request $request, NotificationCenter $center): RedirectResponse
    {
        $center->visibleQuery($request->user())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return redirect()->route('notifications.index')->with('status', 'Notifications marked as read.');
    }

    public function editPreferences(Request $request, NotificationCenter $center): View
    {
        return view('notifications.preferences', [
            'categories' => $center->categories(),
            'preferences' => [
                'portal' => $center->preferencesFor($request->user(), 'portal'),
                'email' => $center->preferencesFor($request->user(), 'email'),
            ],
            'emailEnabled' => (bool) config('notifications.email_enabled'),
        ]);
    }

    public function updatePreferences(Request $request, NotificationCenter $center): RedirectResponse
    {
        $rules = [];

        foreach (array_keys($center->categories()) as $category) {
            $rules['portal.'.$category] = ['required', 'boolean'];
            $rules['email.'.$category] = ['required', 'boolean'];
        }

        $validated = $request->validate($rules);
        $user = $request->user();
        $user->forceFill([
            'notification_preferences' => [
                'portal' => array_map('boolval', $validated['portal']),
                'email' => array_map('boolval', $validated['email']),
            ],
        ])->save();

        return redirect()->route('notifications.preferences')->with('status', 'Notification preferences saved.');
    }

    private function linkForCategory(string $category): string
    {
        return match ($category) {
            'hosting' => route('hosting.index'),
            'domains' => route('domains.index'),
            'billing' => route('billing.invoices.index'),
            'payments' => route('payments.index'),
            'support' => route('support.tickets.index'),
            'security' => route('account.security'),
            default => route('dashboard'),
        };
    }
}
