<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PortalNavigation
{
    /**
     * @param  int  $unreadNotifications  Unread portal notifications used by notification badges.
     * @param  Request|null  $request  Request used to resolve active navigation items.
     * @return array<int, array{label: string, items: array<int, array{label: string, url: string, icon: string, active: bool, badge: int|null}>}>
     */
    public static function groups(int $unreadNotifications = 0, ?Request $request = null): array
    {
        return self::resolve(config('portal.navigation', []), $unreadNotifications, $request);
    }

    /**
     * @param  Request|null  $request  Request used to resolve active navigation items.
     * @return array<int, array{label: string, url: string, icon: string, active: bool, badge: int|null}>
     */
    public static function utility(?Request $request = null): array
    {
        $groups = self::resolve([
            ['label' => '', 'items' => config('portal.utility_navigation', [])],
        ], 0, $request);

        return $groups[0]['items'] ?? [];
    }

    /**
     * @param  array<int, array{label: string, items?: array<int, array<string, mixed>>}>  $groups
     * @return array<int, array{label: string, items: array<int, array{label: string, url: string, icon: string, active: bool, badge: int|null}>}>
     */
    private static function resolve(array $groups, int $unreadNotifications, ?Request $request): array
    {
        $request ??= request();

        return collect($groups)
            ->map(fn (array $group): array => [
                'label' => $group['label'],
                'items' => collect($group['items'] ?? [])
                    ->map(function (array $item) use ($unreadNotifications, $request): array {
                        $badge = ($item['badge'] ?? null) === 'notifications' && $unreadNotifications > 0
                            ? min($unreadNotifications, 99)
                            : null;

                        return [
                            'label' => $item['label'],
                            'url' => route($item['route']),
                            'icon' => $item['icon'],
                            'active' => $request->routeIs(...$item['match']),
                            'badge' => $badge,
                        ];
                    })
                    ->all(),
            ])
            ->all();
    }
}
